<?php

namespace App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking;

use App\Models\Business;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Retail\CourierShipment;
use App\Models\Retail\Integration;
use App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class Redx
{
    private function base(Integration $integration): string
    {
        return !empty($integration->settings['sandbox']) ? 'https://sandbox.redx.com.bd/v1.0.0-beta' : 'https://openapi.redx.com.bd/v1.0.0-beta';
    }

    public function configured(Business $business): Integration
    {
        $integration = Integration::where('business_id', $business->id)->where('provider', 'redx')
            ->whereNull('deleted_at')->where('is_active', true)->first();
        if (!$integration || empty($integration->settings['access_token']) || empty($integration->settings['pickup_store_id'])) {
            throw ValidationException::withMessages(['redx' => t('Configure the REDX token and pickup store first.', 'আগে রেডএক্স টোকেন ও পিকআপ স্টোর কনফিগার করুন।')]);
        }
        return $integration;
    }

    private function http(Integration $integration)
    {
        return Http::acceptJson()->asJson()->withHeaders(['API-ACCESS-TOKEN' => 'Bearer '.$integration->settings['access_token']])->timeout(22);
    }

    public function check(Business $business): bool
    {
        $integration = $this->configured($business);
        return $this->http($integration)->get($this->base($integration).'/pickup/stores')->successful();
    }

    public function book(Business $business, Order $source, array $input): CourierShipment
    {
        if (DB::transactionLevel() > 0) throw ValidationException::withMessages(['redx' => t('Courier network calls cannot run inside a posting transaction.', 'পোস্টিং ট্রানজ্যাকশনের মধ্যে কুরিয়ারের নেটওয়ার্ক অনুরোধ চালানো যাবে না।')]);
        $guard = app(CourierBookingGuard::class);
        $id = (int) $source->id;
        DB::transaction(function () use ($business, $id, $guard) {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $guard->order($business, $id);
        }, 3);
        $integration = $this->configured($business);
        [$order, $shipment] = DB::transaction(function () use ($business, $id, $guard) {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $order = $guard->order($business, $id);
            return [$order, CourierShipment::create(['business_id' => $business->id, 'order_id' => $order->id,
                'provider' => 'redx', 'request_id' => $order->order_no, 'status' => 'processing'])];
        }, 3);
        $payload = [
            'customer_name' => $order->customer_name, 'customer_phone' => $order->customer_phone,
            'customer_address' => $order->customer_address, 'delivery_area_id' => (int) $input['delivery_area_id'],
            'delivery_area' => $input['delivery_area'], 'pickup_store_id' => (int) $integration->settings['pickup_store_id'],
            'merchant_invoice_id' => $order->order_no, 'cash_collection_amount' => DeliveryWorkflow::due($order),
            'parcel_weight' => (float) $input['item_weight'], 'value' => (float) $order->total,
            'instruction' => trim((string) ($input['instruction'] ?? '')), 'is_closed_box' => false,
            'parcel_details_json' => $order->items()->where('business_id', $business->id)->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))->get()
                ->map(fn ($line) => ['name' => (string) $line->name, 'value' => (float) $line->line_total, 'category' => 'Product'])->all(),
        ];
        try {
            $response = $this->http($integration)->post($this->base($integration).'/parcel', $payload);
            $body = $response->json();
            $tracking = data_get($body, 'tracking_id') ?? data_get($body, 'data.tracking_id')
                ?? data_get($body, 'parcel.tracking_id') ?? data_get($body, 'data.tracking_number');
            if (!$response->successful() || !is_scalar($tracking) || !trim((string) $tracking)) {
                $shipment->update(['status' => 'unknown', 'response' => json_encode(['http_code' => $response->status(), 'message' => 'Provider did not return a confirmed tracking ID'])]);
                throw ValidationException::withMessages(['redx' => t('REDX booking is unconfirmed. Check the merchant dashboard before retrying.', 'রেডএক্স বুকিং নিশ্চিত হয়নি। আবার চেষ্টা করার আগে মার্চেন্ট ড্যাশবোর্ড যাচাই করুন।')]);
            }
            $guard->accepted($business, $shipment, (string) $tracking);
            return $shipment->fresh();
        } catch (\Throwable $error) {
            if ($shipment->fresh()->status === 'processing') $shipment->update(['status' => 'unknown']);
            throw $error;
        }
    }

    public function refresh(Business $business, CourierShipment $shipment): void
    {
        abort_unless((int) $shipment->business_id === (int) $business->id && $shipment->provider === 'redx', 403);
        $order = Order::where('business_id', $business->id)->whereNull('deleted_at')->findOrFail($shipment->order_id);
        app(PrimaryWarehouseAvailability::class)->assertCourierLocation($business, $order);
        if (!$shipment->consignment_id) throw ValidationException::withMessages(['redx' => t('Tracking is not confirmed. Verify it in the merchant panel.', 'ট্র্যাকিং নিশ্চিত হয়নি। মার্চেন্ট প্যানেলে যাচাই করুন।')]);
        $integration = $this->configured($business);
        $response = $this->http($integration)->get($this->base($integration).'/parcel/track/'.rawurlencode($shipment->consignment_id));
        if (!$response->successful()) throw ValidationException::withMessages(['redx' => t('Unable to fetch REDX tracking.', 'রেডএক্স ট্র্যাকিং পাওয়া যাচ্ছে না।')]);
        $raw = (string) (data_get($response->json(), 'data.status') ?? data_get($response->json(), 'status') ?? 'submitted');
        $shipment->update(['status' => app(CourierBookingGuard::class)->normalize($raw),
            'response' => json_encode(['raw_provider_status' => mb_substr($raw, 0, 120)])]);
    }
}
