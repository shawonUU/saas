<?php

namespace App\Http\Controllers\Public\Business\Admin\Logistics\Delivery\DeliveryList;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryChangeRequest;
use App\Models\Retail\CourierShipment;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryApprovalService;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkspace;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\LogisticsDeliveryApprovalService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;

class DeliveryController extends Controller
{
    private function context(Request $request, Access $access, string $action = 'view'): array
    {
        $scope = $request->routeIs('business.admin.logistics.*')
            ? ['logistics', 'delivery', 'delivery-list'] : ['ecommerce', 'online-orders', 'fulfillment'];
        $context = $access->check($request, ...[...$scope, $action]);
        $context['permissions'] = $access->permissions($context, ...$scope);
        $context['routePrefix'] = $scope[0] === 'logistics'
            ? 'business.admin.logistics.delivery.delivery-list' : 'business.admin.ecommerce.online-orders.fulfillment';
        return $context;
    }

    public function index(Request $request, Access $access, DeliveryWorkspace $workspace)
    {
        $context = $this->context($request, $access);
        $query = $workspace->query($context['business'], $context['user'], $request);
        if (!$request->routeIs('business.admin.logistics.*')) $query->where('channel', 'online');
        $context['summary'] = $workspace->summary($query);
        $context['state'] = $request->query('state', 'active');
        $context['labels'] = DeliveryWorkflow::labels();
        $context['records'] = Lists::page($workspace->state($query, $context['state']), $request, [
            'id' => 'number', 'order_no' => 'text', 'channel' => 'text', 'customer_name' => 'text',
            'customer_phone' => 'text', 'total' => 'number', 'paid' => 'number', 'credited' => 'number',
            'delivery_status' => 'text', 'courier_name' => 'text', 'rider_name' => 'text',
            'tracking_number' => 'text', 'created_at' => 'date',
        ]);
        $context['pendingDelivery'] = DeliveryChangeRequest::where('business_id', $context['business']->id)
            ->whereNull('deleted_at')->where('approval_status', 'Pending')
            ->whereIn('order_id', $context['records']->pluck('id'))->get()->keyBy('order_id');
        return view('public.business.admin.logistics.delivery.delivery-list.index', $context);
    }

    private function detail(Request $request, int $record, Access $access, DeliveryWorkflow $workflow): array
    {
        $context = $this->context($request, $access);
        $context['record'] = $workflow->query($context['business'], $context['user'])
            ->when(!$request->routeIs('business.admin.logistics.*'), fn ($q) => $q->where('channel', 'online'))
            ->with(['items' => fn ($q) => $q->where('business_id', $context['business']->id)->whereNull('deleted_at')])
            ->findOrFail($record);
        $context['history'] = DeliveryChangeRequest::where('business_id', $context['business']->id)
            ->where('order_id', $record)->whereNull('deleted_at')->latest('id')->paginate(15, ['*'], 'history_page');
        $context['pending'] = DeliveryChangeRequest::where('business_id', $context['business']->id)
            ->where('order_id', $record)->whereNull('deleted_at')->where('approval_status', 'Pending')->latest('id')->first();
        $context['shipment'] = CourierShipment::where('business_id', $context['business']->id)->where('order_id', $record)->latest('id')->first();
        $context['labels'] = DeliveryWorkflow::labels();
        $context['nextStates'] = DeliveryWorkflow::allowedTransitions((string) $context['record']->delivery_status);
        $context['due'] = DeliveryWorkflow::due($context['record']);
        return $context;
    }

    public function show(Request $request, string $business, int $record, Access $access, DeliveryWorkflow $workflow)
    {
        return view('public.business.admin.logistics.delivery.delivery-list.show', $this->detail($request, $record, $access, $workflow));
    }

    public function print(Request $request, string $business, int $record, Access $access, DeliveryWorkflow $workflow)
    {
        return view('public.business.admin.logistics.delivery.delivery-list.print', $this->detail($request, $record, $access, $workflow));
    }

    public function update(Request $request, string $business, int $record, Access $access)
    {
        $context = $this->context($request, $access, 'update');
        // Every browser/API edit must identify the version it was based on. The
        // underlying service keeps older internal callers compatible.
        $request->validate(['expected_version' => 'required|integer|min:1']);
        // The document service repeats ownership, version, transition and final-approval checks under locks.
        $service = $request->routeIs('business.admin.logistics.*')
            ? app(LogisticsDeliveryApprovalService::class) : app(DeliveryApprovalService::class);
        $data = $request->except(['order_id']);
        $data['order_id'] = $record;
        $document = $service->submit($context['business'], $context['user'], $data);
        return back()->with('success', $document->posting_status === 'posted'
            ? t('Delivery updated.', 'ডেলিভারি আপডেট হয়েছে।')
            : t('Delivery change submitted for approval. The current delivery stays unchanged until approval.', 'ডেলিভারির পরিবর্তন অনুমোদনের জন্য জমা হয়েছে। অনুমোদন পর্যন্ত বর্তমান ডেলিভারি অপরিবর্তিত থাকবে।'));
    }
}
