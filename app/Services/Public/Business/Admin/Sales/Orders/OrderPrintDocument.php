<?php

namespace App\Services\Public\Business\Admin\Sales\Orders;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Settings\Business\GeneralSettings\BrandingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Read-only copies of the saved order. Printing never issues or posts a new document. */
final class OrderPrintDocument
{
    public const DOCUMENTS = ['invoice', 'challan', 'bill'];

    public function __construct(private SalesLocation $locations, private BrandingService $branding) {}

    public function prepare(Business $business, BusinessUser $actor, int $orderId): array
    {
        $order = $this->locations->scope(Order::query(), $business, $actor)
            ->whereNull('deleted_at')
            ->with(['items' => fn ($query) => $query->where('business_id', $business->id)
                ->whereNull('deleted_at')
                ->where(fn ($active) => $active->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))
                ->orderBy('id')])
            ->findOrFail($orderId);

        // Historical copies use the document's location, including an archived branch name.
        // They must not acquire the contact details of another selected/current branch.
        $branch = $order->branch_id ? DB::table('branches')->where('business_id', $business->id)
            ->where('id', $order->branch_id)->first(['name', 'name_bn', 'address', 'phone']) : null;
        $warehouseName = $order->warehouse_id ? DB::table('warehouses')->where('business_id', $business->id)
            ->where('branch_id', $order->branch_id)->where('id', $order->warehouse_id)->value('name') : null;
        $restaurantTable = $order->order_type === 'restaurant' && $order->dining_table_id
            ? DB::table('config_dining_tables')->where('business_id', $business->id)
                ->where('branch_id', $order->branch_id)->where('id', $order->dining_table_id)
                ->first(['name', 'name_bn']) : null;

        // Pending refund instructions are not cash refunds. Existing legacy approved returns
        // have a null posting_status; the shared posted scope preserves that compatibility.
        $refunded = round((float) SaleReturn::where('business_id', $business->id)
            ->where('order_id', $order->id)->where('branch_id', $order->branch_id)
            ->where('warehouse_id', $order->warehouse_id)->whereNull('deleted_at')
            ->where('approval_status', 'Approved')->posted()->sum('refunded'), 2);
        $cancelled = $order->status === 'cancelled';
        $reversed = $order->posting_status === 'reversed';
        $posted = $order->approval_status === 'Approved'
            && ($order->posting_status === 'posted' || ($order->posting_status === null && $order->approval_input === null))
            && in_array($order->status, ['confirmed', 'returned'], true);
        $provisional = !$cancelled && !$posted;
        $netTotal = max(0.0, round((float) $order->total - (float) $order->credited, 2));
        $due = $cancelled || $reversed ? 0.0 : max(0.0, round($netTotal - (float) $order->paid, 2));
        $creditBalance = $cancelled || $provisional ? 0.0
            : max(0.0, round((float) $order->paid - $refunded - $netTotal, 2));
        $totalQuantity = round((float) $order->items->sum('quantity'), 3);
        $returnedQuantity = round((float) $order->items->sum('returned_quantity'), 3);
        [$statusLabel, $statusMessage] = $this->status($order, $provisional, $cancelled, $returnedQuantity);

        $printMeta = [
            'branchName' => $branch ? t($branch->name, $branch->name_bn) : null,
            'branchAddress' => $branch?->address,
            'branchPhone' => $branch?->phone,
            'warehouseName' => $warehouseName,
            'restaurantTableName' => $restaurantTable ? t($restaurantTable->name, $restaurantTable->name_bn) : null,
            'guestCount' => $order->order_type === 'restaurant' ? (int) ($order->guest_count ?? 1) : null,
            'logoUrl' => $this->logo($business),
            'statusLabel' => $statusLabel,
            'statusMessage' => $statusMessage,
            'provisional' => $provisional,
            'cancelled' => $cancelled,
            'refunded' => $refunded,
            'due' => $due,
            'creditBalance' => $creditBalance,
            'orderDate' => $order->business_date ? Carbon::parse($order->business_date)->format('d M Y')
                : ($order->created_at?->format('d M Y, h:i A') ?? '—'),
            'channelLabel' => $order->channel === 'online' ? t('Online', 'অনলাইন') : t('Admin', 'অ্যাডমিন'),
            'serviceLabel' => match ($order->service_type) {
                'dine_in' => t('Dine-in', 'ডাইন-ইন'),
                'takeaway' => t('Takeaway', 'টেকঅ্যাওয়ে'),
                'delivery' => t('Delivery', 'ডেলিভারি'),
                'counter' => t('Counter sale', 'কাউন্টার বিক্রয়'),
                default => $order->channel === 'online' ? t('Delivery', 'ডেলিভারি') : t('Not specified', 'উল্লেখ নেই'),
            },
            'deliveryLabel' => DeliveryWorkflow::label($order->delivery_status),
            'totalQuantity' => $totalQuantity,
            'returnedQuantity' => $returnedQuantity,
        ];

        return compact('order', 'printMeta');
    }

    private function status(Order $order, bool $provisional, bool $cancelled, float $returnedQuantity): array
    {
        if ($cancelled) {
            return [t('Cancelled', 'বাতিল'),
                t('Cancelled order. No payment is due. The original order values are shown for reference.',
                    'বাতিল অর্ডার। কোনো টাকা পরিশোধ করতে হবে না। তথ্যের জন্য মূল অর্ডারের পরিমাণ দেখানো হয়েছে।')];
        }
        if ($provisional) {
            $label = match (true) {
                $order->posting_status === 'reversed' => t('Reversed', 'রিভার্স করা হয়েছে'),
                $order->approval_status === 'Rejected' => t('Approval rejected', 'অনুমোদন প্রত্যাখ্যাত'),
                $order->approval_status === 'Cancelled' => t('Approval cancelled', 'অনুমোদন বাতিল'),
                $order->posting_status === 'failed' => t('Posting failed', 'পোস্টিং ব্যর্থ'),
                $order->approval_status === 'Pending' && $order->approval_input !== null => t('Pending approval', 'অনুমোদনের অপেক্ষায়'),
                default => t('Provisional', 'প্রাথমিক'),
            };

            return [$label, t('Provisional copy for review. This is not a posted sale, payment receipt or authorization to dispatch.',
                'পর্যালোচনার জন্য প্রাথমিক কপি। এটি পোস্ট করা বিক্রয়, পরিশোধের রসিদ বা পণ্য পাঠানোর অনুমতি নয়।')];
        }
        if ($order->status === 'returned' || $returnedQuantity > 0 || (float) $order->credited > 0) {
            return [$order->status === 'returned' ? t('Returned', 'রিটার্ন হয়েছে') : t('Partially returned', 'আংশিক রিটার্ন'),
                t('Original order details are retained for reference. This order has a recorded return.',
                    'তথ্যের জন্য মূল অর্ডারের বিবরণ রাখা হয়েছে। এই অর্ডারে রিটার্নের তথ্য রয়েছে।')];
        }

        return [t('Confirmed', 'নিশ্চিত'), ''];
    }

    private function logo(Business $business): ?string
    {
        $path = trim((string) $business->logo);
        if ($path === '') return null;
        $url = str_starts_with($path, 'images/') ? asset($path) : $this->branding->imageUrl($path);

        // Only browser-safe image URL schemes are rendered; no server-side URL fetch occurs.
        return $url && preg_match('~^https?://~i', $url) ? $url : null;
    }
}
