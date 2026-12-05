<?php
namespace App\Http\Controllers\Public\Business\Admin\Finance\Banking\BankReconciliation;
use App\Http\Controllers\Controller;
use App\Models\Accounts\GatewayPayment;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GatewaySettlementController extends Controller {
 public function index(Request $r,Access $a){$v=$a->check($r,'finance','banking','bank-reconciliation');$v['records']=Lists::page(GatewayPayment::where('business_id',$v['business']->id)->where('status','paid')->whereIn('order_id',app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderService::class)->orderIds($v['business'],$v['user'])),$r,['id'=>'number','order_id'=>'number','tran_id'=>'text','amount'=>'number','fee'=>'number','settled_at'=>'date']);$v['pendingSettlements']=\App\Models\Public\Business\Admin\Finance\Banking\BankReconciliation\GatewaySettlementRequest::where('business_id',$v['business']->id)->whereNull('deleted_at')->where('approval_status','Pending')->whereIn('gateway_payment_id',$v['records']->pluck('id'))->get()->keyBy('gateway_payment_id');return view('public.business.admin.retail.gateway_settlements.index',$v);}
 public function settle(Request $r,string $business,int $record,Access $a,\App\Services\Public\Business\Admin\Finance\Banking\BankReconciliation\GatewaySettlementApprovalService $service){
    $v=$a->check($r,'finance','banking','bank-reconciliation','update');$d=$r->validate(['fee'=>'required|numeric|decimal:0,2|min:0|max:99999999','reference'=>'required|string|max:100','request_key'=>'required|uuid']);
    $doc=$service->submit($v['business'],$v['user'],$d+['gateway_payment_id'=>$record]);
    return back()->with('success',$doc->posting_status==='posted'?t('Gateway settlement reconciled.','গেটওয়ে সেটেলমেন্ট হিসাবভুক্ত।'):t('Settlement saved for approval.','সেটেলমেন্ট অনুমোদনের জন্য সংরক্ষিত।'));
 }
}
