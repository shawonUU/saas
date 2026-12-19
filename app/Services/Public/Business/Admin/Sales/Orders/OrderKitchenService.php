<?php

namespace App\Services\Public\Business\Admin\Sales\Orders;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Configurations\KitchenStation;
use App\Models\Ecommerce\CancellationRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Orders\SaleActionRequest;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantPosService;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sends the existing approved order to KDS. It never posts stock or money again. */
final class OrderKitchenService
{
    /** Kitchen operators may have different permissions from the staff who send an order. */
    public function enabled(Business $business): bool
    {
        $module = app(BusinessNavigation::class)->forBusiness($business, null)->firstWhere('slug', 'restaurant');
        return (bool) $module?->menus->firstWhere('slug', 'kitchen-display')?->children->contains('slug', 'kitchen-tickets');
    }

    public function send(Business $business, BusinessUser $actor, int $orderId, int $version): Order
    {
        return DB::transaction(function () use ($business, $actor, $orderId, $version): Order {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            app(ApprovalEngine::class)->authorize($business, $actor, ApprovalActionRegistry::SALE, 'update');
            if (!$this->enabled($business)) {
                $this->fail(t('Kitchen display is not enabled for this business.', 'এই প্রতিষ্ঠানে কিচেন ডিসপ্লে চালু নেই।'));
            }
            $order = app(SalesLocation::class)->scope(Order::query(), $business, $actor)
                ->whereNull('deleted_at')->lockForUpdate()->findOrFail($orderId);
            app(RestaurantPosService::class)->checkVersion($order, $version);
            $this->assertCanPrepare($business, $order);

            // Preserve table service settings and restaurant draft/billing policy.
            if ($order->order_type === 'restaurant') {
                return app(RestaurantPosService::class)->send($business, $orderId, $version);
            }

            $items = $order->items()->where('business_id', $business->id)->whereNull('deleted_at')
                ->where(fn ($query) => $query->whereNull('kitchen_status')->orWhere('kitchen_status', 'draft'))
                ->with(['variant' => fn ($query) => $query->where('business_id', $business->id)
                    ->with(['product' => fn ($product) => $product->where('business_id', $business->id)])])
                ->lockForUpdate()->get();
            if ($items->isEmpty()) {
                return $order; // A duplicate KOT click must not create another batch.
            }
            if ($items->contains(fn ($item) => (float) $item->returned_quantity > 0)) {
                $this->fail(t('Returned items cannot be sent to the kitchen.', 'রিটার্ন হওয়া পণ্য কিচেনে পাঠানো যাবে না।'));
            }
            $stationIds = $items->map(fn ($item) => $item->variant?->product?->kitchen_station_id)->filter()->unique();
            $stations = KitchenStation::where('business_id', $business->id)->where('is_active', true)
                ->where('approval_status', 'Approved')->whereIn('id', $stationIds)->pluck('id');
            if ($stationIds->diff($stations)->isNotEmpty()) {
                $this->fail(t('A product kitchen station is unavailable. Update the product station before sending.', 'পণ্যের কিচেন স্টেশন চালু নেই। পাঠানোর আগে পণ্যের স্টেশন ঠিক করুন।'));
            }
            $batch = (int) $order->items()->where('business_id', $business->id)->max('kitchen_batch') + 1;
            foreach ($items as $item) {
                $item->update([
                    'kitchen_status' => 'queued',
                    'kitchen_station_id' => $item->variant?->product?->kitchen_station_id,
                    'kitchen_batch' => $batch,
                    'sent_at' => now(),
                ]);
            }
            $order->increment('restaurant_version');

            return $order->fresh();
        }, 3);
    }

    public function assertCanPrepare(Business $business, Order $order): void
    {
        abort_unless((int) $order->business_id === (int) $business->id && !$order->deleted_at, 404);
        // Restaurant preparation starts before billing. The former primary-only checkout
        // records posted_at but leaves the common approval fields at their legacy defaults.
        // A submitted approval document must still wait for final posting.
        $restaurantCheck = $order->order_type === 'restaurant'
            && $order->approval_input === null && $order->posting_status === null
            && ($order->status === 'draft' || ($order->status === 'confirmed'
                && $order->branch_id === null && $order->posted_at !== null));
        $posted = $order->status === 'confirmed' && $order->approval_status === 'Approved'
            && ($order->posting_status === 'posted' || ($order->posting_status === null && $order->approval_input === null));
        if (!$restaurantCheck && !$posted) {
            $this->fail(t('Approve and post this order before sending it to the kitchen.', 'কিচেনে পাঠানোর আগে অর্ডারটি অনুমোদন ও পোস্ট করুন।'));
        }
        if ($order->delivery_status !== 'pending') {
            $this->fail(t('This order has already moved to delivery. Kitchen preparation is locked.', 'অর্ডারটি ডেলিভারিতে চলে গেছে। কিচেনে নতুন পরিবর্তন করা যাবে না।'));
        }
        if (SaleActionRequest::where('business_id', $business->id)->where('document_id', $order->id)
                ->where('kind', 'cancel')->where('approval_status', 'Pending')->whereNull('deleted_at')->exists()
            || CancellationRequest::where('business_id', $business->id)->where('order_id', $order->id)
                ->whereIn('status', ['pending', 'awaiting_approval'])->whereNull('deleted_at')->exists()) {
            $this->fail(t('Resolve the pending cancellation before preparing this order.', 'অর্ডার প্রস্তুতের আগে অপেক্ষমাণ বাতিলের আবেদন নিষ্পত্তি করুন।'));
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['kitchen' => $message]);
    }
}
