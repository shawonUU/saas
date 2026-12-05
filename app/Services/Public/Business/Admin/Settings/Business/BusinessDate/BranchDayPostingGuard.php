<?php
namespace App\Services\Public\Business\Admin\Settings\Business\BusinessDate;

use App\Models\Business;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use Illuminate\Support\Facades\DB;

/** Resolve approval execution dates from saved document locations, never from reviewer session. */
final class BranchDayPostingGuard
{
    public function __construct(private BranchDayService $days) {}
    public function forAction(Business $b,string $action,int $id): array
    {
        if(!$this->days->ready())return [];
        $table=BranchAccess::INVENTORY[$action]??BranchAccess::BRANCH_DOCUMENTS[$action]??match($action){Actions::MANUAL_JOURNAL=>'manual_journals',Actions::BANK_TRANSFER=>'cash_transfers',default=>null};
        if(!$table||in_array($action,[Actions::BRANCH_CATALOG,Actions::POS_SETTINGS,Actions::ATTENDANCE],true))return [];
        $doc=DB::table($table)->where('business_id',$b->id)->where('id',$id)->first();abort_unless($doc,404);
        if(isset(BranchAccess::INVENTORY[$action])){
            $warehouses=$action===Actions::TRANSFER?[(int)$doc->from_warehouse_id,(int)$doc->to_warehouse_id]:[(int)$doc->warehouse_id];
            $locations=DB::table('warehouses')->where('business_id',$b->id)->whereIn('id',$warehouses)->get(['id','branch_id']);
            abort_unless($locations->count()===count(array_unique($warehouses)),422,'Invalid document warehouse.');
            $ids=$locations->pluck('branch_id')->map(fn($x)=>(int)$x)->unique()->all();
        }else $ids=$doc->branch_id===null?[]:[(int)$doc->branch_id];
        sort($ids,SORT_NUMERIC);$dates=[];
        foreach($ids as $branch){abort_unless($branch>0,422,'Missing source branch.');$date=$this->days->postingDate($b,$branch);if($date!==null)$dates[$branch]=$date;}
        return $dates;
    }
}
