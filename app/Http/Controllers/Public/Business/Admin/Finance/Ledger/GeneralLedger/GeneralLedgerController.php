<?php
namespace App\Http\Controllers\Public\Business\Admin\Finance\Ledger\GeneralLedger;
use App\Http\Controllers\Controller;
use App\Models\Accounts\JournalLine;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Finance\FinanceReportScope;
use Illuminate\Http\Request;
class GeneralLedgerController extends Controller {
 public function ledger(Request $r,Access $a,FinanceReportScope $scope){$v=$a->check($r,'finance','ledger','general-ledger');$b=$v['business'];$v['title']=t('General Ledger','জেনারেল লেজার');
  $v['financeScope']=$scope->resolve($r,$b,$v['user']);$dates=$scope->dates($r);
  $q=JournalLine::with(['account'=>fn($q)=>$q->where('business_id',$b->id),'journal'=>fn($q)=>$q->where('business_id',$b->id)]);
  $v['records']=Lists::page($scope->lines($q,$b,$v['financeScope'],$dates),$r,['id'=>'number','journal_id'=>'number','account_id'=>'number','debit'=>'number','credit'=>'number','created_at'=>'date']);return view('public.business.admin.retail.reports.ledger',$v);}
}
