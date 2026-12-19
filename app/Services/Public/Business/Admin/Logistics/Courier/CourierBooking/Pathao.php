<?php

namespace App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking;

use App\Models\Business;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Retail\CourierShipment;
use App\Models\Retail\Integration;
use App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class Pathao
{
    private function api(Integration $integration): string
    {
        return !empty($integration->settings['sandbox']) ? 'https://courier-api-sandbox.pathao.com' : 'https://api-hermes.pathao.com';
    }

    private function configured(Business $business): Integration
    {
        $integration = Integration::where('business_id', $business->id)->where('provider', 'pathao')
            ->whereNull('deleted_at')->where('is_active', true)->first();
        if (!$integration) throw ValidationException::withMessages(['courier' => t('Configure and enable Pathao first.', 'আগে পাঠাও কনফিগার করে চালু করুন।')]);
        foreach (['client_id', 'client_secret', 'username', 'password', 'pathao_store_id', 'sender_name', 'sender_phone'] as $field) {
            if (blank($integration->settings[$field] ?? null)) throw ValidationException::withMessages(['courier' => t('Complete the Pathao credentials and pickup details first.', 'আগে পাঠাওয়ের সংযোগ ও পিকআপের তথ্য পূরণ করুন।')]);
        }
        return $integration;
    }

    private function token(Integration $integration): string
    {
        $settings = $integration->settings;
        $response = Http::acceptJson()->timeout(18)->post($this->api($integration).'/aladdin/api/v1/issue-token', [
            'client_id' => $settings['client_id'], 'client_secret' => $settings['client_secret'],
            'username' => $settings['username'], 'password' => $settings['password'], 'grant_type' => 'password',
        ]);
        $token = $response->json('access_token') ?? $response->json('data.access_token');
        if (!$response->successful() || !is_string($token) || !$token) {
            throw ValidationException::withMessages(['courier' => t('Pathao authorization failed. Check the merchant credentials.', 'পাঠাও সংযোগ ব্যর্থ হয়েছে। মার্চেন্টের সংযোগ তথ্য যাচাই করুন।')]);
        }
        return $token;
    }

    public function book(Business $business, Order $source, array $details): CourierShipment
    {
        if (DB::transactionLevel() > 0) throw ValidationException::withMessages(['courier' => t('Courier booking must run outside a posting transaction.', 'পোস্টিং ট্রানজ্যাকশনের বাইরে কুরিয়ার বুকিং করতে হবে।')]);
        $guard = app(CourierBookingGuard::class);
        $id = (int) $source->id;
        DB::transaction(function () use ($business, $id, $guard) {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $guard->order($business, $id);
        }, 3);
        $integration = $this->configured($business);
        $token = $this->token($integration);
        [$order, $shipment] = DB::transaction(function () use ($business, $id, $guard) {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $order = $guard->order($business, $id);
            return [$order, CourierShipment::create(['business_id' => $business->id, 'order_id' => $order->id,
                'provider' => 'pathao', 'status' => 'processing', 'request_id' => $order->order_no])];
        }, 3);
        $settings = $integration->settings;
        $payload = [
            'store_id' => (int) $settings['pathao_store_id'], 'merchant_order_id' => $order->order_no,
            'sender_name' => $settings['sender_name'], 'sender_phone' => $settings['sender_phone'],
            'recipient_name' => $order->customer_name, 'recipient_phone' => $order->customer_phone,
            'recipient_address' => $order->customer_address,
            'special_instruction' => trim((string) ($details['instruction'] ?? '')),
            'delivery_type' => 48, 'item_type' => 2,
            'item_quantity' => max(1, (int) $order->items()->where('business_id', $business->id)->whereNull('deleted_at')->where(fn ($q) => $q->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))->sum('quantity')),
            'item_weight' => (float) $details['item_weight'],
            'amount_to_collect' => \App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow::due($order),
            'item_description' => 'Order '.$order->order_no,
        ];
        // Pathao's official auto-address contract omits all three mapped address identifiers.
        // https://pathao.com/bn/blog/api-merchant-auto-address-feature/
        $manual = ($details['pathao_address_mode'] ?? (isset($details['recipient_city']) ? 'manual' : 'auto')) === 'manual';
        if ($manual) {
            $payload['recipient_city'] = (int) $details['recipient_city'];
            $payload['recipient_zone'] = (int) $details['recipient_zone'];
            if (!empty($details['recipient_area'])) $payload['recipient_area'] = (int) $details['recipient_area'];
        }
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(25)->post($this->api($integration).'/aladdin/api/v1/orders', array_filter($payload, fn ($value) => $value !== null));
            $tracking = $response->json('data.consignment_id');
            if (!$response->successful() || !is_scalar($tracking) || !trim((string) $tracking)) {
                $shipment->update(['status' => 'unknown', 'response' => json_encode(['http_code' => $response->status(), 'message' => 'No confirmed consignment returned'])]);
                throw ValidationException::withMessages(['courier' => t('Pathao did not confirm the booking. Check the merchant panel before retrying.', 'পাঠাও বুকিং নিশ্চিত করেনি। আবার চেষ্টা করার আগে মার্চেন্ট প্যানেল যাচাই করুন।')]);
            }
            $guard->accepted($business, $shipment, (string) $tracking, (string) ($response->json('data.order_status') ?? 'submitted'));
            return $shipment->fresh();
        } catch (\Throwable $error) {
            $shipment->refresh();
            if ($shipment->status === 'processing') $shipment->update(['status' => 'unknown']);
            throw $error;
        }
    }

    public function refresh(Business $business, CourierShipment $shipment): void
    {
        abort_unless((int) $shipment->business_id === (int) $business->id && $shipment->provider === 'pathao', 403);
        $order = Order::where('business_id', $business->id)->whereNull('deleted_at')->findOrFail($shipment->order_id);
        app(PrimaryWarehouseAvailability::class)->assertCourierLocation($business, $order);
        if (!$shipment->consignment_id) throw ValidationException::withMessages(['courier' => t('Tracking is not confirmed. Check the provider dashboard.', 'ট্র্যাকিং নিশ্চিত হয়নি। প্রোভাইডারের ড্যাশবোর্ড যাচাই করুন।')]);
        $integration = $this->configured($business);
        $response = Http::withToken($this->token($integration))->acceptJson()->timeout(18)->get($this->api($integration).'/aladdin/api/v1/orders/'.rawurlencode($shipment->consignment_id).'/info');
        if (!$response->successful()) throw ValidationException::withMessages(['courier' => t('Unable to retrieve courier tracking.', 'কুরিয়ারের ট্র্যাকিং পাওয়া যাচ্ছে না।')]);
        $raw = (string) ($response->json('data.order_status') ?? 'submitted');
        // Provider facts do not bypass the internal delivery approval or record payment receipts.
        $shipment->update(['status' => app(CourierBookingGuard::class)->normalize($raw),
            'response' => json_encode(['raw_provider_status' => mb_substr($raw, 0, 120)])]);
    }
}
