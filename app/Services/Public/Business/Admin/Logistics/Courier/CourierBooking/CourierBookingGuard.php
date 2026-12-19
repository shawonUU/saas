<?php

namespace App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking;

use App\Models\Business;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Retail\CourierShipment;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Reserve under locks, call the provider outside the transaction, then persist only confirmed results. */
final class CourierBookingGuard
{
    public function order(Business $business, int $id): Order
    {
        if (DB::transactionLevel() < 1) $this->fail(t('Courier reservation requires a transaction.', 'কুরিয়ার বুকিংয়ের সংরক্ষণ ট্রানজ্যাকশনের মধ্যে করতে হবে।'));
        $order = Order::where('business_id', $business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
        $workflow = app(DeliveryWorkflow::class);
        $workflow->assertOrder($order);
        app(PrimaryWarehouseAvailability::class)->assertCourierLocation($business, $order);
        if (!in_array($order->delivery_status, ['ready', 'packed'], true)) {
            $this->fail(t('Mark the order Ready for Delivery before booking a courier.', 'কুরিয়ার বুকিংয়ের আগে অর্ডার ডেলিভারির জন্য প্রস্তুত করুন।'));
        }
        $workflow->validateChange($business, $order, 'packed', $workflow->details($order, []), null);
        foreach (['customer_name', 'customer_phone', 'customer_address'] as $field) {
            if (blank($order->{$field})) $this->fail(t('Recipient name, phone and address are required for courier booking.', 'কুরিয়ার বুকিংয়ের জন্য প্রাপকের নাম, ফোন ও ঠিকানা প্রয়োজন।'));
        }
        if (CourierShipment::where('business_id', $business->id)->where('order_id', $order->id)->exists()) {
            $this->fail(t('A courier booking already exists. Review its tracking before submitting again.', 'কুরিয়ার বুকিং আগে থেকেই আছে। আবার জমা দেওয়ার আগে ট্র্যাকিং যাচাই করুন।'));
        }
        if ($this->requiresManualBooking($business)) {
            $this->fail(t('Automatic courier booking is unavailable while a delivery/courier approval workflow applies. Book in the courier portal and submit the tracking through Delivery for approval.',
                'ডেলিভারি/কুরিয়ারের অনুমোদন চালু থাকলে স্বয়ংক্রিয় কুরিয়ার বুকিং হবে না। কুরিয়ার পোর্টালে বুক করে ডেলিভারিতে ট্র্যাকিং জমা দিয়ে অনুমোদন নিন।'));
        }
        return $order;
    }

    public function requiresManualBooking(Business $business): bool
    {
        $registry = app(ApprovalActionRegistry::class);
        $module = DB::table('modules')->where('slug', 'logistics')->whereNull('deleted_at')->first();
        $menu = $module ? DB::table('menus')->where('module_id', $module->id)->where('slug', 'courier')->whereNull('deleted_at')->first() : null;
        $child = $menu ? DB::table('child_menus')->where('menu_id', $menu->id)->where('slug', 'courier-booking')->whereNull('deleted_at')->first() : null;
        $scopes = array_values(array_filter([$module ? 'module:'.$module->id : null,
            $menu ? 'menu:'.$menu->id : null, $child ? 'child:'.$child->id : null]));
        return $registry->configuredWorkflow($business, ApprovalActionRegistry::FULFILLMENT)
            || $registry->configuredWorkflow($business, ApprovalActionRegistry::LOGISTICS_DELIVERY)
            || ($scopes && DB::table('approval_workflows')->where('business_id', $business->id)
                ->where('is_enabled', true)->whereIn('scope_key', $scopes)->exists());
    }

    public function accepted(Business $business, CourierShipment $shipment, string $tracking, string $providerStatus = 'submitted'): void
    {
        DB::transaction(function () use ($business, $shipment, $tracking, $providerStatus) {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $stored = CourierShipment::where('business_id', $business->id)->lockForUpdate()->findOrFail($shipment->id);
            $order = Order::where('business_id', $business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($stored->order_id);
            $stored->update(['status' => 'submitted', 'consignment_id' => $tracking,
                'response' => json_encode(['raw_provider_status' => mb_substr($providerStatus, 0, 120)])]);
            if ($order->status === 'confirmed' && in_array($order->delivery_status, ['ready', 'packed'], true)) {
                // Booking assigns the carrier; packing and physical dispatch remain explicit warehouse actions.
                $order->update(['delivery_method' => 'courier', 'courier_name' => $stored->provider === 'redx' ? 'REDX' : 'Pathao',
                    'tracking_number' => $tracking, 'delivery_version' => (int) $order->delivery_version + 1]);
            }
        }, 3);
    }

    public function normalize(string $status): string
    {
        return match (strtolower(str_replace([' ', '-'], '_', $status))) {
            'delivered', 'delivery_completed' => 'delivered',
            'returned', 'return_to_origin' => 'returned',
            'cancelled', 'canceled' => 'cancelled',
            'in_transit', 'in_delivery', 'picked_up', 'on_the_way', 'out_for_delivery' => 'in_transit',
            default => 'submitted',
        };
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['courier' => $message]);
    }
}
