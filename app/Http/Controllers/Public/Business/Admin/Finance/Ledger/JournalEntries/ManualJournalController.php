<?php
namespace App\Http\Controllers\Public\Business\Admin\Finance\Ledger\JournalEntries;
use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Finance\ChartOfAccounts\LedgerProfile;
use App\Models\Accounts\ManualJournal;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\ManualJournalService;
use Illuminate\Http\Request;
use App\Services\Public\Business\Admin\Finance\FinanceReportScope;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;

class ManualJournalController extends Controller {
 public function index(Request $r,Access $a,FinanceReportScope $scope){$v=$a->check($r,'finance','ledger','journal-entries');$b=$v['business'];app(Accounting::class)->ensure($b);$v['accounts']=LedgerProfile::selectable($b)->orderBy('code')->get();app(BranchAccess::class)->assertBusinessWide($v['business'],$v['user']);$v['financeScope']=$scope->resolve($r,$v['business'],$v['user']);$v['records']=Lists::page($scope->apply(ManualJournal::whereNull('deleted_at')->where('business_id',$b->id),$v['financeScope']),$r,['id'=>'number','branch_id'=>'number','approval_status'=>'text','posting_status'=>'text','reference_no'=>'text','voucher_type'=>'text','description'=>'text','created_at'=>'date']);return view('public.business.admin.retail.manual_journals.index',$v);}
 public function store(Request $r,Access $a,ManualJournalService $service){
    $v=$a->check($r,'finance','ledger','journal-entries','create');
    $document=$service->submit($v['business'],$v['user'],$r->all());
    return redirect()->route('business.admin.finance.ledger.journal-entries.manual.index',['branch_filter'=>$document->branch_id===null?(app(BranchAccess::class)->global($v['business'],$v['user'])?'unallocated':'all'):(string)$document->branch_id])->with('success',$document->posting_status==='posted'?t('Document posted.','ডকুমেন্ট পোস্ট হয়েছে।'):t('Document saved for approval. No financial posting yet.','অনুমোদনের জন্য ডকুমেন্ট সংরক্ষিত। এখনো আর্থিক পোস্টিং হয়নি।'));
 }
}
