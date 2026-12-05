<?php
namespace App\Http\Controllers\Public\Business\Admin\Purchase\Receiving;
use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Models\Configurations\Variant;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class PurchaseController extends Controller {
 public function index(Request $r,Access $a){$v=$a->check($r,'purchase','receiving');$v['title']='Goods Receipts';$v['records']=Lists::page(app(DocumentLocation::class)->scope(Purchase::query(),$v['business'],$v['user']),$r,['id'=>'number','warehouse_id'=>'number','purchase_no'=>'text','supplier_id'=>'number','total'=>'number','paid'=>'number','approval_status'=>'text','posting_status'=>'text','created_at'=>'date']);return view('public.business.admin.purchase.receiving.index',$v);}
 public function create(Request $r,Access $a){$v=$a->check($r,'purchase','receiving', null, 'create');$v['title']='Receive Inventory';$v['warehouses']=app(DocumentLocation::class)->choices($v['business'],$v['user'])->get();$v['variants']=Variant::with('product')->where('business_id',$v['business']->id)->where('is_active',true)->whereHas('product',fn($q)=>$q->where('business_id',$v['business']->id)->where('is_active',true)->where('track_stock',true))->get();$v['suppliers']=DB::table('config_suppliers')->where('business_id',$v['business']->id)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->get();return view('public.business.admin.purchase.receiving.form',$v);}
 public function store(Request $r,Access $a,Purchases $service){$v=$a->check($r,'purchase','receiving', null,'create');$d=$r->validate(['warehouse_id'=>'nullable|integer|min:1','request_key'=>'required|uuid','supplier_id'=>['nullable',Rule::exists('config_suppliers','id')->where('business_id',$v['business']->id)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')],'notes'=>'nullable|string|max:255','items'=>'required|array|min:1|max:100','items.*.variant_id'=>'required|integer','items.*.quantity'=>'required|numeric|gt:0|max:999999','items.*.cost'=>'required|numeric|min:0|max:99999999','pay_amount'=>'nullable|numeric|min:0','payment_method'=>'nullable|in:cash,bank']);
  $p=$service->create($v['business'],$d,$v['user']);return redirect()->route('business.admin.purchase.receiving.index')->with('success',$p->posting_status==='posted'?t('Inventory received and accounts posted.','স্টক গ্রহণ এবং হিসাব পোস্ট হয়েছে।'):t('Goods receipt saved; pending approval. Nothing posted.','পণ্য গ্রহণ সংরক্ষিত; অনুমোদনের অপেক্ষায়। কোনো পোস্টিং হয়নি।'));}
}
