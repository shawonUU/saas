<?php
namespace App\Http\Controllers\Public\Business\Admin\Purchase\PurchaseOrders;

use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Models\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrder;
use App\Models\Configurations\Variant;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderService;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PurchaseOrderController extends Controller
{
    public function index(Request $r,Access $a){$v=$a->check($r,'purchase','purchase-orders');$v['title']='Purchase Orders';$v['records']=Lists::page(app(DocumentLocation::class)->scope(PurchaseOrder::query(),$v['business'],$v['user']),$r,['id'=>'number','warehouse_id'=>'number','po_no'=>'text','status'=>'text','approval_status'=>'text','supplier_id'=>'number','total'=>'number','created_at'=>'date']);return view('public.business.admin.purchase.purchase-orders.index',$v);}
    public function create(Request $r,Access $a){$v=$a->check($r,'purchase','purchase-orders',null,'create');$v['title']='New Purchase Order';$v['warehouses']=app(DocumentLocation::class)->choices($v['business'],$v['user'])->get();$v['variants']=Variant::with('product')->where('business_id',$v['business']->id)->where('is_active',true)->whereHas('product',fn($q)=>$q->where('business_id',$v['business']->id)->where('is_active',true))->get();$v['suppliers']=DB::table('config_suppliers')->where('business_id',$v['business']->id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->get();return view('public.business.admin.purchase.purchase-orders.form',$v);}
    public function store(Request $r,Access $a,PurchaseOrderService $service)
    {
        $v=$a->check($r,'purchase','purchase-orders',null,'create');$b=$v['business'];
        $d=$r->validate(['warehouse_id'=>'nullable|integer|min:1','request_key'=>'required|uuid','intent'=>'nullable|in:draft,submit','supplier_id'=>['required',Rule::exists('config_suppliers','id')->where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')],'notes'=>'nullable|string|max:1000','items'=>'required|array|min:1|max:100','items.*.variant_id'=>'required|integer','items.*.quantity'=>'required|numeric|gt:0|max:999999','items.*.cost'=>'required|numeric|min:0|max:99999999']);
        $po=$service->createDraft($b,$v['user'],$d);
        return redirect()->route('business.admin.purchase.purchase-orders.show',['record'=>$po->id])->with('success',$po->status==='submitted'?t('Purchase order pending approval.','ক্রয় আদেশ অনুমোদনের অপেক্ষায়।'):t('Purchase order saved.','ক্রয় আদেশ সংরক্ষিত।'));
    }
    public function show(Request $r,string $business,int $record,Access $a)
    {
        $v=$a->check($r,'purchase','purchase-orders');
        $v['po']=app(DocumentLocation::class)->scope(PurchaseOrder::query(),$v['business'],$v['user'])->whereNull('deleted_at')
            ->with(['items'=>fn($q)=>$q->where('business_id',$v['business']->id)->whereNull('deleted_at'),
                'items.variant'=>fn($q)=>$q->where('business_id',$v['business']->id),
                'items.variant.product'=>fn($q)=>$q->where('business_id',$v['business']->id)->withTrashed(),
                'receipts'=>fn($q)=>$q->where('business_id',$v['business']->id)->whereNull('deleted_at'),
                'warehouse'=>fn($q)=>$q->where('business_id',$v['business']->id)])->findOrFail($record);
        $v['pendingReceipts']=app(Purchases::class)->pendingQuantities($v['business'],$v['po']);
        $v['canViewPoReceive']=(bool)$v['modules']->firstWhere('slug','inventory')?->menus->contains('slug','po-receive');
        $v['canLegacyReceive']=(bool)$v['modules']->firstWhere('slug','purchase')?->menus->contains('slug','receiving')
            && ($a->permissions($v,'purchase','receiving')['create']??false);
        return view('public.business.admin.purchase.purchase-orders.show',$v);
    }
    // Retain the existing URL/name for compatibility. This now SUBMITS rather than bypasses approval.
    public function approve(Request $r,string $business,int $record,Access $a,ApprovalEngine $approval)
    {
        $v=$a->check($r,'purchase','purchase-orders',null,'update');app(DocumentLocation::class)->scope(PurchaseOrder::query(),$v['business'],$v['user'])->findOrFail($record);$approval->submit($v['business'],$v['user'],Actions::PO,$record,'update');
        return back()->with('success',t('Purchase order submitted. Check its approval status.','ক্রয় আদেশ জমা হয়েছে। অনুমোদনের অবস্থা দেখুন।'));
    }
    public function receive(Request $r,string $business,int $record,Access $a,Purchases $purchases)
    {
        $v=$a->check($r,'purchase','receiving',null,'create');
        $d=$r->validate(['request_key'=>'required|uuid','items'=>'required|array|min:1|max:100','items.*.id'=>'required|integer','items.*.quantity'=>'required|numeric|min:0|max:999999','pay_amount'=>'nullable|numeric|min:0','payment_method'=>'nullable|in:cash,bank']);
        $p=$purchases->create($v['business'],$d,$v['user'],$record);
        return back()->with('success',$p->posting_status==='posted'?t('Stock received and accounts posted.','স্টক গ্রহণ ও হিসাব পোস্ট হয়েছে।'):t('Goods receipt saved; pending approval. Nothing posted.','পণ্য গ্রহণ সংরক্ষিত; অনুমোদনের অপেক্ষায়। কোনো পোস্টিং হয়নি।'));
    }
}
