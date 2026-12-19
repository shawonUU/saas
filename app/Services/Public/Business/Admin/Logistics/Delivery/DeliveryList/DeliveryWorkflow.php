<?php

namespace App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Retail\CourierShipment;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Delivery moves goods operationally. Stock, credits and payments use their existing document services. */
final class DeliveryWorkflow
{
    public const STATES = ['pending', 'ready', 'packed', 'shipped', 'delivered', 'failed', 'returned'];
    public const QUEUE_STATES = ['ready', 'packed', 'shipped', 'delivered', 'failed', 'returned'];
    public const FIELDS = ['delivery_method', 'courier_name', 'rider_name', 'rider_phone',
        'tracking_number', 'delivery_instructions', 'customer_name', 'customer_phone', 'customer_address'];

    public static function labels(): array
    {
        return [
            'pending' => t('Not ready for delivery', 'ডেলিভারির জন্য প্রস্তুত নয়'),
            'ready' => t('Ready to pack', 'প্যাকিংয়ের জন্য প্রস্তুত'),
            'packed' => t('Packed / ready to dispatch', 'প্যাকিং শেষ / পাঠানোর জন্য প্রস্তুত'),
            'shipped' => t('Out for delivery', 'ডেলিভারির পথে'),
            'delivered' => t('Delivered', 'ডেলিভারি সম্পন্ন'),
            'failed' => t('Delivery failed', 'ডেলিভারি ব্যর্থ'),
            'returned' => t('Returned to store', 'স্টোরে ফেরত এসেছে'),
        ];
    }

    public static function label(?string $state): string
    {
        return self::labels()[$state ?? 'pending'] ?? t('Unknown', 'অজানা');
    }

    /** Same-state updates save assignment/contact details; terminal delivery records are immutable. */
    public static function allowedTransitions(string $state): array
    {
        return match ($state) {
            'ready' => ['ready', 'packed'],
            'packed' => ['packed', 'shipped'],
            'shipped' => ['delivered', 'failed'],
            'failed' => ['ready', 'returned'],
            'returned' => ['ready'],
            default => [],
        };
    }

    public static function due(Order $order): float
    {
        return max(0, round((float) $order->total - (float) $order->paid - (float) $order->credited, 2));
    }

    public function query(Business $business, BusinessUser $actor)
    {
        return app(SalesLocation::class)->scope(Order::query(), $business, $actor)
            ->whereNull('deleted_at')->whereIn('status', ['confirmed', 'returned'])
            ->where(fn ($q) => $q->where('service_type', 'delivery')->orWhere('channel', 'online'))
            ->where('approval_status', 'Approved')
            ->where(fn ($q) => $q->whereNull('posting_status')->orWhere('posting_status', 'posted'))
            ->whereIn('delivery_status', self::QUEUE_STATES);
    }

    public function assertOrder(Order $order): void
    {
        if ($order->status !== 'confirmed' || $order->approval_status !== 'Approved'
            || ($order->posting_status !== null && $order->posting_status !== 'posted')) {
            $this->fail(t('Confirm and approve the sale before delivery.', 'ডেলিভারির আগে বিক্রয় নিশ্চিত ও অনুমোদন করুন।'));
        }
        if ($order->service_type !== 'delivery' && $order->channel !== 'online') {
            $this->fail(t('This order is not a delivery order.', 'এটি ডেলিভারি অর্ডার নয়।'));
        }
    }

    public function assertNoBlockingRequests(Business $business, Order $order, ?int $exceptDelivery = null): void
    {
        $pending = DB::table('delivery_change_requests')->where('business_id', $business->id)
            ->where('order_id', $order->id)->whereNull('deleted_at')->where('approval_status', 'Pending');
        if ($exceptDelivery !== null) $pending->where('id', '!=', $exceptDelivery);
        if ($pending->exists()) {
            $this->fail(t('A delivery change is awaiting approval. Review it before continuing.', 'ডেলিভারির পরিবর্তন অনুমোদনের অপেক্ষায় আছে। আগে সেটি পর্যালোচনা করুন।'));
        }
        if (DB::table('sales_action_requests')->where('business_id', $business->id)
            ->where('document_id', $order->id)->where('kind', 'cancel')
            ->whereNull('deleted_at')->where('approval_status', 'Pending')->exists()
            || DB::table('ecommerce_cancellation_requests')->where('business_id', $business->id)
                ->where('order_id', $order->id)->whereNull('deleted_at')->where('status', 'pending')->exists()) {
            $this->fail(t('Review the pending cancellation before continuing with delivery.', 'ডেলিভারি চালুর আগে অপেক্ষমাণ বাতিলের অনুরোধ পর্যালোচনা করুন।'));
        }
        if (CourierShipment::where('business_id', $business->id)->where('order_id', $order->id)
            ->whereIn('status', ['processing', 'unknown'])->exists()) {
            $this->fail(t('Resolve the uncertain courier booking in the merchant panel first.', 'আগে মার্চেন্ট প্যানেলে অনিশ্চিত কুরিয়ার বুকিং যাচাই করুন।'));
        }
    }

    private function assertNoReturn(Business $business, Order $order): void
    {
        if ((float) $order->credited > 0
            || DB::table('returns')->where('business_id', $business->id)->where('order_id', $order->id)
                ->whereNull('deleted_at')->whereIn('approval_status', ['Pending', 'Approved'])->exists()
            || DB::table('ecommerce_return_requests')->where('business_id', $business->id)->where('order_id', $order->id)
                ->whereNull('deleted_at')->whereIn('status', ['pending', 'posted'])->exists()) {
            $this->fail(t('This order has a return or credit. Create a new sale to send replacement goods.', 'এই অর্ডারে রিটার্ন বা ক্রেডিট আছে। নতুন পণ্য পাঠাতে নতুন বিক্রয় তৈরি করুন।'));
        }
    }

    private function assertKitchenComplete(Order $order): void
    {
        $items = $order->items()->where('business_id', $order->business_id)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))->get(['kitchen_status']);
        if ($items->isEmpty()) $this->fail(t('An empty order cannot be sent for delivery.', 'খালি অর্ডার ডেলিভারিতে পাঠানো যাবে না।'));
        $sent = $items->contains(fn ($item) => in_array($item->kitchen_status, ['queued', 'preparing', 'ready', 'served'], true));
        $required = $order->order_type === 'restaurant'
            && app(RestaurantWorkflow::class)->forOrder($order)['kitchen_mode'] === 'required';
        if (($sent || $required) && $items->contains(fn ($item) => !in_array($item->kitchen_status, ['ready', 'served'], true))) {
            $this->fail(t('Finish every kitchen item before sending this order for delivery.', 'ডেলিভারিতে পাঠানোর আগে কিচেনের সব আইটেম প্রস্তুত করুন।'));
        }
    }

    /** Authorized, non-financial handoff from Sales. Repeated clicks do not create duplicate queue entries. */
    public function markReady(Business $business, BusinessUser $actor, int $orderId): Order
    {
        return DB::transaction(function () use ($business, $actor, $orderId) {
            $engine = app(ApprovalEngine::class);
            $engine->lockBusiness($business);
            $engine->authorize($business, $actor, ApprovalActionRegistry::SALE, 'update');
            app(SalesLocation::class)->target($business, $actor, 'orders', $orderId);
            $order = Order::where('business_id', $business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($orderId);
            $this->assertOrder($order);
            if ($order->delivery_status === 'ready') return $order;
            if ($order->delivery_status !== 'pending') {
                $this->fail(t('This order is already in delivery. Use Delivery & Logistics to continue.', 'অর্ডার ইতোমধ্যে ডেলিভারিতে আছে। ডেলিভারি ও লজিস্টিকস থেকে পরবর্তী কাজ করুন।'));
            }
            $this->assertNoBlockingRequests($business, $order);
            $this->assertNoReturn($business, $order);
            $this->assertKitchenComplete($order);
            $order->update(['delivery_status' => 'ready', 'delivery_ready_at' => now(),
                'delivery_version' => (int) $order->delivery_version + 1]);
            return $order->fresh();
        }, 3);
    }

    public function details(Order $order, array $input): array
    {
        $details = [];
        foreach (self::FIELDS as $field) {
            $value = array_key_exists($field, $input) ? $input[$field] : $order->{$field};
            $details[$field] = is_string($value) ? (trim($value) ?: null) : $value;
        }
        $details['delivery_method'] = $details['delivery_method'] ?: 'courier';
        return $details;
    }

    public function validateChange(Business $business, Order $order, string $next, array $details, ?string $reason, ?int $exceptDelivery = null): void
    {
        $this->assertOrder($order);
        $this->assertNoBlockingRequests($business, $order, $exceptDelivery);
        if (!in_array($next, self::allowedTransitions((string) $order->delivery_status), true)) {
            $this->fail(t('This delivery step is not available. Refresh the order and follow the next action.', 'এই ডেলিভারি ধাপটি এখন প্রযোজ্য নয়। অর্ডার রিফ্রেশ করে পরবর্তী কাজ করুন।'));
        }
        if (in_array($next, ['failed', 'returned', 'delivered'], true) && blank($reason)) {
            $this->fail(t('Add a delivery confirmation or a reason for this outcome.', 'ডেলিভারি নিশ্চিত করার বিবরণ অথবা ফলাফলের কারণ লিখুন।'), 'reason');
        }
        if (in_array($next, ['packed', 'shipped'], true)) $this->assertNoReturn($business, $order);
        if ($next === 'ready' && in_array($order->delivery_status, ['failed', 'returned'], true)) {
            $this->assertNoReturn($business, $order);
            if (CourierShipment::where('business_id', $business->id)->where('order_id', $order->id)
                ->whereIn('status', ['submitted', 'processing', 'unknown', 'in_transit'])->exists()) {
                $this->fail(t('Close or resolve the current courier shipment before retrying delivery.', 'ডেলিভারি পুনরায় শুরুর আগে বর্তমান কুরিয়ার শিপমেন্টের সমাধান করুন।'));
            }
        }
        if (!in_array($details['delivery_method'] ?? '', ['courier', 'own_rider'], true)) {
            $this->fail(t('Choose a delivery method.', 'ডেলিভারির পদ্ধতি নির্বাচন করুন।'), 'delivery_method');
        }
        $booked = CourierShipment::where('business_id', $business->id)->where('order_id', $order->id)
            ->whereNotNull('consignment_id')->whereIn('status', ['submitted', 'processing', 'in_transit'])->exists();
        if ($booked) {
            foreach (array_diff(self::FIELDS, ['delivery_instructions']) as $field) {
                if ((string) ($details[$field] ?? '') !== (string) ($order->{$field} ?? '')) {
                    $this->fail(t('A confirmed courier booking exists. Keep its recipient and carrier details unchanged.', 'নিশ্চিত কুরিয়ার বুকিং আছে। বুকিংয়ের প্রাপক ও বাহকের তথ্য অপরিবর্তিত রাখুন।'), $field);
                }
            }
        }
        // Recipient and carrier details become immutable once the parcel has left the store.
        if ($order->delivery_status === 'shipped') {
            foreach (self::FIELDS as $field) {
                if ((string) ($details[$field] ?? '') !== (string) ($order->{$field} ?? '')) {
                    $this->fail(t('Recipient and carrier details cannot change while a parcel is out for delivery.', 'পার্সেল ডেলিভারির পথে থাকলে প্রাপক বা বাহকের তথ্য পরিবর্তন করা যাবে না।'), $field);
                }
            }
        }
        if ($next === 'shipped') {
            foreach (['customer_name', 'customer_phone', 'customer_address'] as $field) {
                if (blank($details[$field] ?? null)) {
                    $this->fail(t('Complete the recipient name, phone and address before dispatch.', 'পাঠানোর আগে প্রাপকের নাম, ফোন ও ঠিকানা পূরণ করুন।'), $field);
                }
            }
            $required = ($details['delivery_method'] ?? '') === 'own_rider'
                ? ['rider_name', 'rider_phone'] : ['courier_name', 'tracking_number'];
            foreach ($required as $field) {
                if (blank($details[$field] ?? null)) {
                    $this->fail(t('Assign the rider and phone, or the courier and tracking number, before dispatch.', 'পাঠানোর আগে রাইডার ও ফোন অথবা কুরিয়ার ও ট্র্যাকিং নম্বর দিন।'), $field);
                }
            }
        }
    }

    /** Called only by an authorized final approval, inside the existing document transaction. */
    public function apply(Order $order, string $next, array $details, ?string $reason): void
    {
        $changes = $details + ['delivery_status' => $next, 'delivery_version' => (int) $order->delivery_version + 1];
        if ($next === 'shipped') {
            $changes['dispatched_at'] = now();
            $changes['delivery_attempts'] = (int) $order->delivery_attempts + 1;
            $changes['delivery_failure_reason'] = null;
        } elseif ($next === 'delivered') {
            $changes['delivered_at'] = now();
            $changes['delivery_failure_reason'] = null;
        } elseif (in_array($next, ['failed', 'returned'], true)) {
            $changes['delivery_failure_reason'] = $reason;
            if ($next === 'returned') $changes['delivery_returned_at'] = now();
        } elseif ($next === 'ready') {
            $changes['delivery_ready_at'] = now();
            if (in_array($order->delivery_status, ['failed', 'returned'], true)
                && (string) ($details['tracking_number'] ?? '') === (string) ($order->tracking_number ?? '')) {
                // A returned/cancelled consignment must never silently become the next dispatch label.
                $changes['tracking_number'] = null;
            }
        }
        $order->update($changes);
    }

    private function fail(string $message, string $field = 'delivery_status'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
