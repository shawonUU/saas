<?php

namespace App\Http\Controllers\Public\Business\Admin\Sales\Orders;

use App\Http\Controllers\Controller;
use App\Models\Configurations\Variant;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Sales\Orders\SalesOrderApprovalService;
use App\Services\Public\Business\Admin\Sales\Orders\SaleCancellationApprovalService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $r, Access $a, \App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace $workspace)
    {
        $v = $a->check($r, 'sales', 'orders');
        $v['title'] = t('All Orders', 'সকল অর্ডার');
        $query = $workspace->query($v['business'], $v['user'], $r);
        $v['records'] = Lists::page($query, $r, [
            'id'=>'number', 'order_no'=>'text', 'channel'=>'text', 'service_type'=>'text',
            'customer_name'=>'text', 'total'=>'number', 'paid'=>'number', 'status'=>'text',
            'approval_status'=>'text', 'posting_status'=>'text', 'delivery_status'=>'text',
            'created_at'=>'date',
        ]);
        $ids=$v['records']->getCollection()->pluck('id')->map(fn($id)=>(int)$id)->all();
        $v['kitchenByOrder']=$workspace->kitchen($ids,(int)$v['business']->id);
        $v['shipments']=\App\Models\Retail\CourierShipment::where('business_id',$v['business']->id)
            ->whereIn('order_id',$ids)->orderByDesc('id')->get()->unique('order_id')->keyBy('order_id');
        $v['salesPermissions']=$a->permissions($v,'sales','orders');
        $v['canRestaurant']=$v['modules']->firstWhere('slug','sales')?->menus->contains('slug','restaurant-pos') ?? false;
        $v['canOnline']=$v['modules']->firstWhere('slug','ecommerce')?->menus->contains('slug','online-orders') ?? false;
        $v['canLogistics']=$v['modules']->firstWhere('slug','logistics')?->menus->contains('slug','delivery') ?? false;
        $v['restaurantPermissions']=$v['canRestaurant'] ? $a->permissions($v,'sales','restaurant-pos') : [];
        $v['onlinePermissions']=$v['canOnline'] ? $a->permissions($v,'ecommerce','online-orders','online-order-list') : [];
        $v['deliveryPermissions']=$v['canLogistics'] ? $a->permissions($v,'logistics','delivery','delivery-list') : [];
        return view('public.business.admin.sales.orders.index', $v);
    }

    public function create(Request $r, Access $a)
    {
        $v = $a->check($r, 'sales', 'orders', null, 'create');
        $v['title'] = 'New Sale';
        $v['warehouses']=app(\App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation::class)->choices($v['business'],$v['user'])->get();
        $v['warehouse']=app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->choose($v['business'],$v['user'],$r->integer('warehouse_id')?:null);
        $v['variants'] = Variant::with('product')->where('business_id', $v['business']->id)->where('is_active', true)->get()->filter(fn ($x) => $x->product?->is_active && ! $x->product?->is_ingredient);
        $v['variants']=app(\App\Services\Public\Business\Admin\Configurations\Products\BranchCatalogPricing::class)->visible($v['business'],(int)$v['warehouse']->branch_id,$v['variants']);
        $localStocks=DB::table('warehouse_stocks')->where('business_id',$v['business']->id)->where('warehouse_id',$v['warehouse']->id)->pluck('quantity','variant_id');
        $v['variants']->each(fn($variant)=>$variant->setAttribute('stock',max(0,min((float)$variant->stock,(float)($localStocks[$variant->id]??0)))));
        $v['customers'] = DB::table('business_customers')->where('approval_status','Approved')->whereNull('deleted_at')->where('business_id', $v['business']->id)->where('is_active', true)->get();
        $v['taxes'] = DB::table('config_taxes')->where('approval_status','Approved')->whereNull('deleted_at')->where('business_id', $v['business']->id)->where('is_active', true)->get();
        $v['channel'] = 'admin';

        return view('public.business.admin.sales.orders.form', $v);
    }

    public function store(Request $r, Access $a, SalesOrderApprovalService $service)
    {
        $v = $a->check($r, 'sales', 'orders', null, 'create');
        $b = $v['business'];
        $d = $this->rules($r, $b->id);
        $order = $service->submit($b, $v['user'], $d);

        return redirect()->route('business.admin.sales.orders.show', ['order' => $order->id])->with('success', $order->posting_status==='posted'?t('Sale posted with accounting entries.', 'বিক্রয় ও হিসাব পোস্ট হয়েছে।'):t('Sale saved for approval. No stock or accounts posted.', 'বিক্রয় অনুমোদনের জন্য সংরক্ষিত। স্টক বা হিসাব পোস্ট হয়নি।'));
    }

    public static function rules(Request $r, int $businessId): array
    {
        return $r->validate(['warehouse_id'=>'nullable|integer|min:1','request_key' => 'nullable|string|max:90', 'customer_id' => ['nullable', Rule::exists('business_customers', 'id')->where('business_id', $businessId)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')],
            'customer_name' => 'nullable|string|max:255', 'customer_phone' => 'nullable|string|max:40', 'customer_address' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1|max:100', 'items.*.variant_id' => 'required|integer', 'items.*.quantity' => 'required|numeric|gt:0|max:999999',
            'discount' => 'nullable|numeric|min:0', 'coupon_code' => 'nullable|string|max:50', 'tax_id' => 'nullable|integer', 'shipping' => 'nullable|numeric|min:0',
            'pay_amount' => 'nullable|numeric|min:0', 'payment_method' => 'nullable|in:cash,bank', 'payment_reference' => 'nullable|string|max:255']);
    }

    public function show(Request $r, Access $a, string $business, ?int $order = null)
    {
        $v = $a->check($r, 'sales', 'orders');
        $v['title'] = 'Order Details';
        $v['order'] = $order ? app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(Order::query(),$v['business'],$v['user'])->whereNull('deleted_at')->where(fn($q)=>$q->where('status','!=','draft')->orWhereNotNull('approval_input'))->with(['items' => fn ($q) => $q->where(fn ($x) => $x->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))->with('variant')])->findOrFail($order) : null;
        $v['orders'] = app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(Order::query(),$v['business'],$v['user'])->whereNull('deleted_at')->where(fn($q)=>$q->where('status','!=','draft')->orWhereNotNull('approval_input'))->latest()->limit(100)->get();

        $v['cancellations']=$order?app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(\App\Models\Public\Business\Admin\Sales\Orders\SaleActionRequest::query(),$v['business'],$v['user'])->where('kind','cancel')->where('document_id',$order)->whereNull('deleted_at')->latest('id')->limit(20)->get():collect();
        $v['orderBranch']=$v['order']?DB::table('branches')->where('business_id',$v['business']->id)->where('id',$v['order']->branch_id)->value('name'):null;
        $v['orderWarehouse']=$v['order']?DB::table('warehouses')->where('business_id',$v['business']->id)->where('id',$v['order']->warehouse_id)->value('name'):null;
        return view('public.business.admin.sales.orders.show', $v);
    }

    public function cancel(Request $r, string $business, int $order, Access $a, SaleCancellationApprovalService $service)
    {
        $v = $a->check($r, 'sales', 'orders', null, 'delete');
        $record = app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(Order::query(),$v['business'],$v['user'])->whereNull('deleted_at')->where(fn($q)=>$q->where('status','!=','draft')->orWhereNotNull('approval_input'))->findOrFail($order);
        $data=$r->validate(['request_key'=>'required|uuid','reason'=>'nullable|string|max:255']);$instruction=$service->submit($v['business'],$v['user'],$data+['order_id'=>$record->id]);

        return back()->with('success', $instruction->posting_status==='posted'?t('Unpaid order cancelled and stock/accounts reversed.', 'অপরিশোধিত অর্ডার বাতিল; স্টক ও হিসাব ফেরত হয়েছে।'):t('Cancellation saved for approval. Order is still active until final approval.','বাতিল আবেদন সংরক্ষিত। শেষ অনুমোদনের আগে অর্ডার সক্রিয়।'));
    }
}
