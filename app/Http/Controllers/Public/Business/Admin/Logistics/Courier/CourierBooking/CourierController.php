<?php

namespace App\Http\Controllers\Public\Business\Admin\Logistics\Courier\CourierBooking;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Retail\CourierShipment;
use App\Models\Retail\Integration;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking\Pathao;
use App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking\Redx;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CourierController extends Controller
{
    private function context(Request $request, Access $access, string $action = 'view'): array
    {
        $scope = $request->routeIs('business.admin.logistics.*')
            ? ['logistics', 'courier', 'courier-booking'] : ['ecommerce', 'online-orders', 'fulfillment'];
        $context = $access->check($request, ...[...$scope, $action]);
        $context['permissions'] = $access->permissions($context, ...$scope);
        $context['onlineOnly'] = $scope[0] === 'ecommerce';
        return $context;
    }

    private function orders(array $context)
    {
        return app(SalesLocation::class)->scope(Order::query(), $context['business'], $context['user'])
            ->whereNull('deleted_at')->where(fn ($q) => $q->where('service_type', 'delivery')->orWhere('channel', 'online'))
            ->when($context['onlineOnly'], fn ($q) => $q->where('channel', 'online'));
    }

    public function index(Request $request, Access $access, DeliveryWorkflow $workflow)
    {
        $context = $this->context($request, $access);
        $filter = $request->validate(['order_id' => 'nullable|integer|min:1']);
        $context['manualBooking'] = app(\App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking\CourierBookingGuard::class)->requiresManualBooking($context['business']);
        $context['records'] = Lists::page(CourierShipment::where('business_id', $context['business']->id)
            ->whereNull('deleted_at')->whereIn('order_id', $this->orders($context)->select('orders.id'))
            ->with(['order' => fn ($q) => $q->where('business_id', $context['business']->id)]),
            $request, ['id' => 'number', 'order_id' => 'number', 'provider' => 'text', 'consignment_id' => 'text', 'status' => 'text', 'created_at' => 'date']);
        $context['orders'] = $workflow->query($context['business'], $context['user'])
            ->when($context['onlineOnly'], fn ($q) => $q->where('channel', 'online'))
            ->where('status', 'confirmed')->whereIn('delivery_status', ['ready', 'packed'])
            ->whereNotIn('id', CourierShipment::where('business_id', $context['business']->id)->select('order_id'))
            ->when(!empty($filter['order_id']), fn ($q) => $q->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $filter['order_id']]))
            ->latest()->limit(150)->get();
        $context['integrations'] = Integration::where('business_id', $context['business']->id)
            ->where('is_active', true)->whereNull('deleted_at')->whereIn('provider', ['pathao', 'redx'])->pluck('provider')->all();
        return view('public.business.admin.logistics.courier.courier-booking.index', $context);
    }

    public function book(Request $request, Access $access, Pathao $pathao, Redx $redx)
    {
        $context = $this->context($request, $access, 'create');
        if (!$request->filled('pathao_address_mode')) $request->merge(['pathao_address_mode' => $request->filled('recipient_city') ? 'manual' : 'auto']);
        $data = $request->validate([
            'order_id' => 'required|integer', 'provider' => 'required|in:pathao,redx',
            'pathao_address_mode' => 'nullable|in:auto,manual',
            'recipient_city' => 'required_if:pathao_address_mode,manual|nullable|integer|min:1',
            'recipient_zone' => 'required_if:pathao_address_mode,manual|nullable|integer|min:1',
            'recipient_area' => 'nullable|integer|min:1',
            'delivery_area_id' => 'required_if:provider,redx|nullable|integer|min:1',
            'delivery_area' => 'required_if:provider,redx|nullable|string|max:180',
            'item_weight' => 'required|numeric|between:0.1,50', 'instruction' => 'nullable|string|max:255',
        ]);
        $order = $this->orders($context)->where('status', 'confirmed')->whereIn('delivery_status', ['ready', 'packed'])->findOrFail($data['order_id']);
        if ($data['provider'] === 'redx') $redx->book($context['business'], $order, $data);
        else $pathao->book($context['business'], $order, $data);
        return back()->with('success', t('Courier booking confirmed. Pack and dispatch the parcel from Delivery.', 'কুরিয়ার বুকিং নিশ্চিত হয়েছে। ডেলিভারি থেকে পার্সেল প্যাক ও পাঠান।'));
    }

    public function refresh(Request $request, string $business, int $record, Access $access, Pathao $pathao, Redx $redx)
    {
        $context = $this->context($request, $access, 'update');
        $shipment = CourierShipment::where('business_id', $context['business']->id)->whereNull('deleted_at')
            ->whereIn('order_id', $this->orders($context)->select('orders.id'))->findOrFail($record);
        if ($shipment->provider === 'redx') $redx->refresh($context['business'], $shipment);
        elseif ($shipment->provider === 'pathao') $pathao->refresh($context['business'], $shipment);
        else abort(422, t('Unknown courier provider.', 'অজানা কুরিয়ার প্রোভাইডার।'));
        return back()->with('success', t('Provider tracking refreshed. Confirm delivery outcomes in Delivery; payment balances are unchanged.', 'প্রোভাইডারের ট্র্যাকিং আপডেট হয়েছে। ডেলিভারিতে ফলাফল নিশ্চিত করুন; পেমেন্টের ব্যালেন্স অপরিবর্তিত।'));
    }

    public function resetUnknown(Request $request, string $business, int $record, Access $access)
    {
        $context = $this->context($request, $access, 'delete');
        $request->validate(['provider_checked' => 'accepted']);
        DB::transaction(function () use ($context, $record) {
            \App\Models\Business::whereKey($context['business']->id)->lockForUpdate()->firstOrFail();
            $shipment = CourierShipment::where('business_id', $context['business']->id)->whereNull('deleted_at')
                ->whereIn('order_id', $this->orders($context)->select('orders.id'))->lockForUpdate()->findOrFail($record);
            abort_unless($shipment->status === 'unknown' && !$shipment->consignment_id, 422,
                t('Only unconfirmed bookings without tracking can be cleared after checking the courier panel.', 'কুরিয়ার প্যানেল যাচাই করে শুধু ট্র্যাকিংবিহীন অনিশ্চিত বুকিং রিসেট করা যাবে।'));
            // This is an unconfirmed transport reservation, not a posted financial/stock document.
            $shipment->delete();
        }, 3);
        return back()->with('success', t('Unconfirmed booking cleared after merchant verification. You may submit a new booking.', 'মার্চেন্ট যাচাইয়ের পর অনিশ্চিত বুকিং রিসেট হয়েছে। নতুন বুকিং করতে পারেন।'));
    }
}
