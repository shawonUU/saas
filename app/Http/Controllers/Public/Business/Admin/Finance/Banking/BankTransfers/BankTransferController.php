<?php
namespace App\Http\Controllers\Public\Business\Admin\Finance\Banking\BankTransfers;
use App\Http\Controllers\Controller;
use App\Models\Accounts\CashTransfer;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Finance\Banking\BankTransfers\BankTransferService;
use Illuminate\Http\Request;
use App\Services\Public\Business\Admin\Finance\FinanceReportScope;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
class BankTransferController extends Controller {
 public function index(Request $r,Access $a,FinanceReportScope $scope){$v=$a->check($r,'finance','banking','bank-transfers');app(BranchAccess::class)->assertBusinessWide($v['business'],$v['user']);$v['financeScope']=$scope->resolve($r,$v['business'],$v['user']);$v['records']=Lists::page($scope->apply(CashTransfer::whereNull('deleted_at')->where('business_id',$v['business']->id),$v['financeScope']),$r,['id'=>'number','branch_id'=>'number','approval_status'=>'text','posting_status'=>'text','direction'=>'text','amount'=>'number','reference_no'=>'text','created_at'=>'date']);return view('public.business.admin.retail.bank_transfers.index',$v);}
 public function store(Request $r,Access $a,BankTransferService $service){
    $v=$a->check($r,'finance','banking','bank-transfers','create');
    $document=$service->submit($v['business'],$v['user'],$r->all());
    return redirect()->route('business.admin.finance.banking.bank-transfers.index',['branch_filter'=>$document->branch_id===null?(app(BranchAccess::class)->global($v['business'],$v['user'])?'unallocated':'all'):(string)$document->branch_id])->with('success',$document->posting_status==='posted'?t('Document posted.','ডকুমেন্ট পোস্ট হয়েছে।'):t('Document saved for approval. No financial posting yet.','অনুমোদনের জন্য ডকুমেন্ট সংরক্ষিত। এখনো আর্থিক পোস্টিং হয়নি।'));
 }
}
