<?php
namespace App\Http\Controllers\Public\Business\Admin\Finance\FinancialReports;
use App\Http\Controllers\Controller;
use App\Models\Accounts\JournalLine;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Finance\FinanceReportScope;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use Illuminate\Http\Request;
class FinancialReportController extends Controller {
 public function cash(Request $r,Access $a,FinanceReportScope $scope){
  $v=$a->check($r,'finance','financial-reports','cash-flow');$b=$v['business'];$v['title']=t('Cash & Bank Movements','নগদ ও ব্যাংক লেনদেন');
  $v['financeScope']=$scope->resolve($r,$b,$v['user']);$dates=$scope->dates($r);
  $q=JournalLine::with(['account'=>fn($q)=>$q->where('business_id',$b->id),'journal'=>fn($q)=>$q->where('business_id',$b->id)])->whereHas('account',fn($q)=>$q->where('business_id',$b->id)->whereIn('code',['1000','1100']));
  $v['records']=Lists::page($scope->lines($q,$b,$v['financeScope'],$dates),$r,['id'=>'number','journal_id'=>'number','account_id'=>'number','debit'=>'number','credit'=>'number','created_at'=>'date']);return view('public.business.admin.retail.reports.cash',$v);
 }
 public function trial(Request $r,Access $a,FinanceReportScope $scope){$v=$a->check($r,'finance','financial-reports','trial-balance');$v['title']=t('Trial Balance','ট্রায়াল ব্যালেন্স');return $this->balance($r,$v,'trial',$scope);}
 public function profit(Request $r,Access $a,FinanceReportScope $scope){$v=$a->check($r,'finance','financial-reports','profit-loss');$v['title']=t('Profit & Loss','লাভ-ক্ষতি');return $this->balance($r,$v,'profit',$scope);}
 public function sheet(Request $r,Access $a,FinanceReportScope $scope){$v=$a->check($r,'finance','financial-reports','balance-sheet');$v['title']=t('Consolidated Balance Sheet','সমন্বিত ব্যালেন্স শিট');return $this->balance($r,$v,'sheet',$scope);}
 private function balance(Request $r,array $v,string $mode,FinanceReportScope $scope){
  $b=$v['business'];$v['mode']=$mode;$v['financeScope']=$scope->resolve($r,$b,$v['user'],$mode==='sheet');$dates=$scope->dates($r,$mode==='sheet');
  app(Accounting::class)->ensure($b);$v['accounts']=$scope->balances($b,$v['financeScope'],$dates);
  return view('public.business.admin.retail.reports.balance',$v);
 }
}
