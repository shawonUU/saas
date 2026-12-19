<?php

namespace App\Http\Controllers\Public\Business\Admin\Sales\Orders;

use App\Http\Controllers\Controller;
use App\Models\Configurations\Variant;
use App\Models\Ecommerce\CancellationRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Orders\SaleActionRequest;
use App\Models\Retail\CourierShipment;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Configurations\Products\BranchCatalogPricing;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Restaurant\KitchenDisplay\KitchenTickets\KitchenTicketService;
use App\Services\Public\Business\Admin\Sales\Orders\CancelSale;
use App\Services\Public\Business\Admin\Sales\Orders\OrderKitchenService;
use App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace;
use App\Services\Public\Business\Admin\Sales\Orders\SaleCancellationApprovalService;
use App\Services\Public\Business\Admin\Sales\Orders\SalesOrderApprovalService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request, Access $access, OrderWorkspace $workspace)
    {
        return $this->listing($request, $access, $workspace, 'orders');
    }

    protected function listing(Request $request, Access $access, OrderWorkspace $workspace, string $menu, bool $onlineOnly = false)
    {
        $view = $access->check($request, 'sales', $menu);
        $view['onlineOnly'] = $onlineOnly;
        $view['title'] = $onlineOnly ? t('Online Orders', 'অনলাইন অর্ডার') : t('All Orders', 'সকল অর্ডার');
        $view['records'] = Lists::page($workspace->query($view['business'], $view['user'], $request, $onlineOnly ? 'online' : null), $request, [
            'id' => 'number', 'order_no' => 'text', 'channel' => 'text', 'order_type' => 'text', 'service_type' => 'text',
            'customer_name' => 'text', 'customer_phone' => 'text', 'total' => 'number', 'paid' => 'number', 'credited' => 'number',
            'status' => 'text', 'approval_status' => 'text', 'posting_status' => 'text', 'delivery_status' => 'text', 'created_at' => 'date',
        ]);
        $ids = $view['records']->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $view['kitchenByOrder'] = $workspace->kitchen($ids, (int) $view['business']->id);
        $view['shipments'] = CourierShipment::where('business_id', $view['business']->id)->whereNull('deleted_at')
            ->whereIn('order_id', $ids)->orderByDesc('id')->get()->unique('order_id')->keyBy('order_id');
        $view = $this->withPermissions($view, $access);

        return view('public.business.admin.sales.orders.index', $view);
    }

    public function create(Request $request, Access $access)
    {
        $view = $access->check($request, 'sales', 'create-order', null, 'create');
        // Posting remains on the existing Orders approval policy and effective permission.
        $access->check($request, 'sales', 'orders', null, 'create');
        $view['title'] = t('Create Order', 'অর্ডার তৈরি');
        $view['warehouses'] = app(DocumentLocation::class)->choices($view['business'], $view['user'])->get();
        $warehouseId = $request->integer('warehouse_id') ?: (int) old('warehouse_id', 0) ?: null;
        $view['warehouse'] = app(SalesLocation::class)->choose($view['business'], $view['user'], $warehouseId);
        $view['variants'] = Variant::with('product')->where('business_id', $view['business']->id)->where('is_active', true)
            ->where('approval_status', 'Approved')->whereNull('deleted_at')->get()->filter(fn ($variant) =>
                $variant->product?->is_active && !$variant->product?->is_ingredient
                && $variant->product?->approval_status === 'Approved' && !$variant->product?->deleted_at);
        $view['variants'] = app(BranchCatalogPricing::class)->visible($view['business'], (int) $view['warehouse']->branch_id, $view['variants']);
        $localStocks = DB::table('warehouse_stocks')->where('business_id', $view['business']->id)
            ->where('warehouse_id', $view['warehouse']->id)->pluck('quantity', 'variant_id');
        $view['variants']->each(fn ($variant) => $variant->setAttribute('stock', max(0, min((float) $variant->stock, (float) ($localStocks[$variant->id] ?? 0)))));
        $view['customers'] = DB::table('business_customers')->where('approval_status', 'Approved')->whereNull('deleted_at')
            ->where('business_id', $view['business']->id)->where('is_active', true)->orderBy('name')->get();
        $view['taxes'] = DB::table('config_taxes')->where('approval_status', 'Approved')->whereNull('deleted_at')
            ->where('business_id', $view['business']->id)->where('is_active', true)->orderBy('name')->get();
        $view['channel'] = 'admin';
        $view = $this->withPermissions($view, $access);

        return view('public.business.admin.sales.orders.form', $view);
    }

    public function store(Request $request, Access $access, SalesOrderApprovalService $service)
    {
        $view = $access->check($request, 'sales', 'create-order', null, 'create');
        $access->check($request, 'sales', 'orders', null, 'create');
        $request->validate(['request_key' => 'required|uuid']);
        $order = $service->submit($view['business'], $view['user'], self::rules($request, (int) $view['business']->id));

        return redirect()->route('business.admin.sales.orders.show', ['order' => $order->id])->with('success',
            $order->posting_status === 'posted'
                ? t('Order created. Open the order to continue fulfillment.', 'অর্ডার তৈরি হয়েছে। পরবর্তী কাজের জন্য অর্ডারটি খুলুন।')
                : t('Order saved for approval. Preparation and delivery become available after final approval.', 'অর্ডার অনুমোদনের জন্য সংরক্ষিত। চূড়ান্ত অনুমোদনের পরে প্রস্তুত ও ডেলিভারি করা যাবে।'));
    }

    public static function rules(Request $request, int $businessId): array
    {
        return $request->validate([
            'warehouse_id' => 'nullable|integer|min:1', 'request_key' => 'nullable|uuid',
            'service_type' => 'nullable|in:counter,takeaway,delivery',
            'customer_id' => ['nullable', Rule::exists('business_customers', 'id')->where('business_id', $businessId)
                ->where('approval_status', 'Approved')->where('is_active', true)->whereNull('deleted_at')],
            'customer_name' => 'nullable|string|max:255', 'customer_phone' => 'nullable|string|max:40',
            'customer_address' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1|max:100', 'items.*.variant_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|numeric|decimal:0,3|min:0.001|max:999999',
            'discount' => 'nullable|numeric|min:0|max:999999999999', 'coupon_code' => 'nullable|string|max:50',
            'tax_id' => 'nullable|integer', 'shipping' => 'nullable|numeric|min:0|max:999999999999',
            'pay_amount' => 'nullable|numeric|decimal:0,2|min:0|max:999999999999',
            'payment_method' => 'nullable|in:cash,bank', 'payment_reference' => 'nullable|string|max:255',
        ]);
    }

    public function show(Request $request, Access $access, string $business, ?int $order = null)
    {
        $view = $access->check($request, 'sales', 'orders');
        $view['title'] = t('Order Details', 'অর্ডারের বিস্তারিত');
        $scope = app(SalesLocation::class)->scope(Order::query(), $view['business'], $view['user'])->whereNull('deleted_at');
        $view['order'] = $order ? (clone $scope)->with(['items' => fn ($query) => $query
            ->where('business_id', $view['business']->id)->whereNull('deleted_at')
            ->where(fn ($active) => $active->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))
            ->with(['variant' => fn ($variant) => $variant->where('business_id', $view['business']->id)])])->findOrFail($order) : null;
        $view['orders'] = $order ? collect() : (clone $scope)->latest('id')->limit(100)->get();
        $view['cancellations'] = $order ? app(SalesLocation::class)->scope(SaleActionRequest::query(), $view['business'], $view['user'])
            ->where('kind', 'cancel')->where('document_id', $order)->whereNull('deleted_at')->latest('id')->limit(20)->get() : collect();
        $view['orderBranch'] = $order ? DB::table('branches')->where('business_id', $view['business']->id)->where('id', $view['order']->branch_id)->value('name') : null;
        $view['orderWarehouse'] = $order ? DB::table('warehouses')->where('business_id', $view['business']->id)->where('id', $view['order']->warehouse_id)->value('name') : null;
        $view['kitchenByOrder'] = app(OrderWorkspace::class)->kitchen($order ? [$order] : [], (int) $view['business']->id);
        $view['shipments'] = $order ? CourierShipment::where('business_id', $view['business']->id)->whereNull('deleted_at')
            ->where('order_id', $order)->latest('id')->limit(20)->get()->unique('order_id')->keyBy('order_id') : collect();
        $view = $this->withPermissions($view, $access);
        $view['canCancelOrder'] = false;
        if ($order && ($view['salesPermissions']['delete'] ?? false) && !$view['cancellations']->contains('approval_status', 'Pending')
            && !CancellationRequest::where('business_id', $view['business']->id)->where('order_id', $order)
                ->whereIn('status', ['pending', 'awaiting_approval'])->whereNull('deleted_at')->exists()) {
            try {
                app(CancelSale::class)->validate($view['business'], $view['order']);
                $view['canCancelOrder'] = true;
            } catch (ValidationException) {
                // Show actions only when the same service-side rules allow them.
            }
        }

        return view('public.business.admin.sales.orders.show', $view);
    }

    public function sendKot(Request $request, string $business, int $order, Access $access, OrderKitchenService $kitchen)
    {
        $view = $access->check($request, 'sales', 'orders', null, 'update');
        $data = $request->validate(['version' => 'required|integer|min:1']);
        $kitchen->send($view['business'], $view['user'], $order, (int) $data['version']);
        return back()->with('success', t('KOT sent. The order is now in the kitchen queue.', 'KOT পাঠানো হয়েছে। অর্ডারটি এখন কিচেনের তালিকায় আছে।'));
    }

    public function readyDelivery(Request $request, string $business, int $order, Access $access, DeliveryWorkflow $delivery)
    {
        $view = $access->check($request, 'sales', 'orders', null, 'update');
        $delivery->markReady($view['business'], $view['user'], $order);
        return back()->with('success', t('Order moved to Delivery & Logistics.', 'অর্ডারটি ডেলিভারি ও লজিস্টিকসের তালিকায় পাঠানো হয়েছে।'));
    }

    public function kot(Request $request, string $business, int $order, Access $access, KitchenTicketService $kitchen)
    {
        $view = $access->check($request, 'sales', 'orders');
        $view['order'] = $kitchen->find($view['business'], $order, $view['user']);
        $view['orderData'] = $kitchen->snapshot($view['business'], $view['order'], $view['user']);
        $view['branchName'] = DB::table('branches')->where('business_id', $view['business']->id)->where('id', $view['order']->branch_id)->value('name');
        $view['warehouseName'] = DB::table('warehouses')->where('business_id', $view['business']->id)->where('id', $view['order']->warehouse_id)->value('name');
        $view['backUrl'] = route('business.admin.sales.orders.show', ['order' => $order]);
        return view('public.business.admin.sales.restaurant-pos.kot', $view);
    }

    public function cancel(Request $request, string $business, int $order, Access $access, SaleCancellationApprovalService $service)
    {
        $view = $access->check($request, 'sales', 'orders', null, 'delete');
        $record = app(SalesLocation::class)->scope(Order::query(), $view['business'], $view['user'])->whereNull('deleted_at')->findOrFail($order);
        $data = $request->validate(['request_key' => 'required|uuid', 'reason' => 'required|string|max:255']);
        $instruction = $service->submit($view['business'], $view['user'], $data + ['order_id' => $record->id]);
        return back()->with('success', $instruction->posting_status === 'posted'
            ? t('Order cancelled. Stock and accounts were reversed.', 'অর্ডার বাতিল হয়েছে। স্টক ও হিসাব ফেরত হয়েছে।')
            : t('Cancellation submitted for approval.', 'বাতিলের আবেদন অনুমোদনের জন্য পাঠানো হয়েছে।'));
    }

    protected function withPermissions(array $view, Access $access): array
    {
        $hasMenu = fn (string $module, string $menu): bool => (bool) $view['modules']->firstWhere('slug', $module)?->menus->contains('slug', $menu);
        $view['canOrders'] = $hasMenu('sales', 'orders');
        $view['canCreateMenu'] = $hasMenu('sales', 'create-order');
        $view['canOnlineList'] = $hasMenu('sales', 'online-orders');
        $view['canRestaurant'] = $hasMenu('sales', 'restaurant-pos');
        $view['canOnline'] = (bool) $view['modules']->firstWhere('slug', 'ecommerce')?->menus->firstWhere('slug', 'online-orders')?->children->contains('slug', 'online-order-list');
        $view['canLogistics'] = (bool) $view['modules']->firstWhere('slug', 'logistics')?->menus->firstWhere('slug', 'delivery')?->children->contains('slug', 'delivery-list');
        $view['canReturns'] = $hasMenu('sales', 'returns');
        $view['canKitchen'] = app(OrderKitchenService::class)->enabled($view['business']);
        $view['salesPermissions'] = $view['canOrders'] ? $access->permissions($view, 'sales', 'orders') : [];
        $view['createPermissions'] = $view['canCreateMenu'] ? $access->permissions($view, 'sales', 'create-order') : [];
        $view['restaurantPermissions'] = $view['canRestaurant'] ? $access->permissions($view, 'sales', 'restaurant-pos') : [];
        $view['onlinePermissions'] = $view['canOnline'] ? $access->permissions($view, 'ecommerce', 'online-orders', 'online-order-list') : [];
        $view['deliveryPermissions'] = $view['canLogistics'] ? $access->permissions($view, 'logistics', 'delivery', 'delivery-list') : [];
        $view['returnPermissions'] = $view['canReturns'] ? $access->permissions($view, 'sales', 'returns') : [];
        $view['deliveryLabels'] = DeliveryWorkflow::labels();
        return $view;
    }
}
