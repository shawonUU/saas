<?php
namespace App\Services\Public\Business\Admin\Finance;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Finance\ChartOfAccounts\LedgerProfile;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A report scope is an authorization boundary, not just a UI filter. NULL remains historical/shared. */
final class FinanceReportScope
{
    public function __construct(private BranchAccess $access,private DocumentLocation $locations) {}
    public function resolve(Request $request,Business $business,BusinessUser $actor,bool $balanceSheet=false): array
    {
        $current=$this->locations->selectedBranch($business,$actor);
        $global=$this->access->global($business,$actor);
        $historical=DB::table('branches')->where('business_id',$business->id)->orderBy('name')->get(['id','name']);
        $single=$historical->count()===1;
        $allowed=$global?$historical:$this->access->allowed($business,$actor);
        $mayConsolidate=$global||$single;
        $options=[];
        if($mayConsolidate)$options['all']=t('All branches / consolidated','সব শাখা / সমন্বিত');
        if($global)$options['unallocated']=t('Unallocated / shared','অনির্ধারিত / কেন্দ্রীয়');
        foreach($allowed as $branch)$options[(string)$branch->id]=$branch->name;
        if($balanceSheet){
            abort_unless($mayConsolidate,403,'A complete business balance sheet requires business-wide access.');
            $options=['all'=>$options['all']];
        }
        $raw=$request->query('branch_filter');
        if($raw===null||$raw==='')$filter=$balanceSheet||$single?'all':(string)$current;
        else {if(!is_string($raw)||!array_key_exists($raw,$options))abort(403,'Report branch is not available to this user.');$filter=$raw;}
        if(!array_key_exists($filter,$options))abort(403,'Report branch is not available to this user.');
        return ['filter'=>$filter,'options'=>$options,'label'=>$options[$filter],'names'=>$allowed->pluck('name','id')->all(),'consolidated'=>$filter==='all','central_access'=>$mayConsolidate];
    }
    public function apply($query,array $scope,string $column='branch_id')
    {
        if($scope['filter']==='unallocated')return $query->whereNull($column);
        if($scope['filter']!=='all')return $query->where($column,(int)$scope['filter']);
        return $query;
    }
    public function dates(Request $request,bool $balanceSheet=false): array
    {
        $rules=['to'=>'nullable|date_format:Y-m-d'];
        if(!$balanceSheet)$rules['from']='nullable|date_format:Y-m-d';
        $dates=$request->validate($rules);
        if(!empty($dates['from'])&&!empty($dates['to'])&&$dates['from']>$dates['to'])throw ValidationException::withMessages(['to'=>'End date must not precede start date.']);
        if($balanceSheet&&$request->filled('from'))throw ValidationException::withMessages(['from'=>'Balance sheet is cumulative through the end date.']);
        return $dates;
    }
    public function journalQuery(Business $business,array $scope,array $dates=[])
    {
        $query=DB::table('journals')->where('journals.business_id',$business->id);
        $this->apply($query,$scope,'journals.branch_id');
        if(!empty($dates['from']))$query->whereDate('journals.posted_at','>=',$dates['from']);
        if(!empty($dates['to']))$query->whereDate('journals.posted_at','<=',$dates['to']);
        return $query;
    }
    public function lines($query,Business $business,array $scope,array $dates=[])
    {
        return $query->where('journal_lines.business_id',$business->id)->whereIn('journal_lines.journal_id',$this->journalQuery($business,$scope,$dates)->select('journals.id'));
    }
    public function balances(Business $business,array $scope,array $dates=[])
    {
        $totals=$this->lines(DB::table('journal_lines'),$business,$scope,$dates)->groupBy('journal_lines.account_id')->select('journal_lines.account_id')->selectRaw('SUM(journal_lines.debit) AS debit, SUM(journal_lines.credit) AS credit');
        return LedgerProfile::withActivity($business, 'scoped_totals.account_id')->leftJoinSub($totals,'scoped_totals',fn($j)=>$j->on('scoped_totals.account_id','=','accounts.id'))->select('accounts.id','accounts.code','accounts.name','accounts.type')->selectRaw('COALESCE(scoped_totals.debit,0) AS debit, COALESCE(scoped_totals.credit,0) AS credit')->orderBy('accounts.code')->get();
    }
}
