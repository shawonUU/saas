<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use Illuminate\Support\Facades\{DB,Schema};

/** Read-only checks. IDs are never reassigned, balances never recalculated. */
final class BranchIntegrityCheck
{
    public const LOCATED = ['purchase_orders','purchases','orders','returns','sales_action_requests','finance_payment_requests','delivery_change_requests','gateway_settlement_requests'];
    public const BRANCH_ONLY = ['warehouses','expenses','journals','payments','stock_movements','manual_journals','cash_transfers','config_dining_areas','config_dining_tables','restaurant_reservations','branch_day_settings','branch_day_closures','branch_variant_settings','branch_variant_requests','branch_restaurant_pos_settings','branch_pos_setting_requests','hr_attendances','business_user_branches','hr_employee_branches'];
    /** Compare every non-null reference against both tenant identity and existence. Historical inactive rows remain valid. */
    private function broken(string $table,string $column,string $target): int
    {
        return DB::table($table.' as d')->leftJoin($target.' as p',fn($j)=>$j->on('p.id','=','d.'.$column)->on('p.business_id','=','d.business_id'))
            ->whereNotNull('d.'.$column)->whereNull('p.id')->count();
    }
    public function inspect(): array
    {
        $errors=[];$warnings=[];$counts=[];
        $required=['businesses'=>['id','deleted_at'],'branches'=>['id','business_id','default_key','is_default','is_active','approval_status','deleted_at'],'business_users'=>['id','business_id','all_branches','is_active','approval_status','deleted_at'],
            'approval_requests'=>['id','business_id','action_key','subject_table','subject_id','approval_status','requested_by','current_assignee_id','submission_permission'],
            'approval_deferred_actions'=>['business_id','approval_request_id','approval_status'],
            'hr_employees'=>['business_id','id','primary_branch_id','business_user_id'], 'hr_employee_requests'=>['business_id','employee_id','primary_branch_id'],
            'warehouse_stocks'=>['business_id','warehouse_id','variant_id'],'variants'=>['id','business_id'], 'stock_transfers'=>['business_id','from_warehouse_id','to_warehouse_id'],
            'business_user_branches'=>['business_id','business_user_id','branch_id'],'hr_employee_branches'=>['business_id','employee_id','branch_id'],'hr_attendances'=>['business_id','employee_id','branch_id']];
        foreach(self::LOCATED as $table)$required[$table]=array_unique(array_merge($required[$table]??[],['business_id','branch_id','warehouse_id']));
        foreach(self::BRANCH_ONLY as $table)$required[$table]=array_unique(array_merge($required[$table]??[],['business_id','branch_id']));
        foreach($required as $table=>$fields){if(!Schema::hasTable($table)){$errors[]='Missing table '.$table;continue;}foreach($fields as $field)if(!Schema::hasColumn($table,$field))$errors[]='Missing column '.$table.'.'.$field;}
        if($errors)return compact('errors','warnings','counts');
        $check=function(string $label,int $n)use(&$errors,&$counts){$counts[$label]=$n;if($n>0)$errors[]=$label.': '.$n;};
        $review=function(string $label,int $n)use(&$warnings,&$counts){$counts[$label]=$n;if($n>0)$warnings[]=$label.': '.$n;};
        $check('Businesses without exactly one usable default branch',DB::table('businesses as b')->whereNull('b.deleted_at')->whereRaw('(SELECT COUNT(*) FROM branches x WHERE x.business_id=b.id AND x.default_key=1 AND x.is_default=1 AND x.is_active=1 AND x.approval_status=? AND x.deleted_at IS NULL) <> 1',['Approved'])->count());
        foreach(array_unique(array_merge(self::LOCATED,self::BRANCH_ONLY)) as $table)$check($table.' invalid branch reference',$this->broken($table,'branch_id','branches'));
        foreach(self::LOCATED as $table){
            $check($table.' incomplete branch/warehouse pair',DB::table($table)->where(fn($q)=>$q->where(fn($x)=>$x->whereNull('branch_id')->whereNotNull('warehouse_id'))->orWhere(fn($x)=>$x->whereNotNull('branch_id')->whereNull('warehouse_id')))->count());
            $check($table.' invalid warehouse reference',$this->broken($table,'warehouse_id','warehouses'));
            $check($table.' warehouse belongs to another branch',DB::table($table.' as d')->join('warehouses as w',fn($j)=>$j->on('w.id','=','d.warehouse_id')->on('w.business_id','=','d.business_id'))->whereNotNull('d.branch_id')->where(fn($q)=>$q->whereNull('w.branch_id')->orWhereColumn('w.branch_id','!=','d.branch_id'))->count());
        }
        $check('Warehouses missing branch',DB::table('warehouses')->whereNull('branch_id')->count());
        foreach(['business_user_branches'=>['business_user_id'=>'business_users'],'hr_employee_branches'=>['employee_id'=>'hr_employees'],'hr_attendances'=>['employee_id'=>'hr_employees'],'hr_employee_requests'=>['employee_id'=>'hr_employees','primary_branch_id'=>'branches'],'hr_employees'=>['primary_branch_id'=>'branches','business_user_id'=>'business_users'],'warehouse_stocks'=>['warehouse_id'=>'warehouses','variant_id'=>'variants'],'stock_transfers'=>['from_warehouse_id'=>'warehouses','to_warehouse_id'=>'warehouses'],'approval_requests'=>['requested_by'=>'business_users','current_assignee_id'=>'business_users']] as $table=>$refs){
            foreach($refs as $field=>$target)$check($table.' invalid '.$field,$this->broken($table,$field,$target));
        }
        $check('Stock movement warehouse and branch mismatch',DB::table('stock_movements as m')->join('warehouses as w',fn($j)=>$j->on('w.id','=','m.warehouse_id')->on('w.business_id','=','m.business_id'))->whereNotNull('m.branch_id')->where(fn($q)=>$q->whereNull('w.branch_id')->orWhereColumn('m.branch_id','!=','w.branch_id'))->count());
        $check('Stock movement invalid warehouse reference',$this->broken('stock_movements','warehouse_id','warehouses'));
        $check('Pending document requests without current assignee',DB::table('approval_requests')->whereNotNull('action_key')->where('approval_status','Pending')->whereNull('current_assignee_id')->count());
        $check('Pending requests assigned to the requester',DB::table('approval_requests')->whereNotNull('action_key')->where('approval_status','Pending')->whereColumn('current_assignee_id','requested_by')->count());
        $check('Pending request has invalid stored permission',DB::table('approval_requests')->whereNotNull('action_key')->where('approval_status','Pending')->whereNotNull('submission_permission')->whereNotIn('submission_permission',['create','update','delete'])->count());
        $review('Pre-upgrade pending document requests without recorded submission permission',DB::table('approval_requests')->where('approval_status','Pending')->whereNotNull('action_key')->whereNull('submission_permission')->count());
        $registry=app(ApprovalActionRegistry::class);$actions=$registry->actions();
        $check('Pending requests with unknown action key',DB::table('approval_requests')->where('approval_status','Pending')->whereNotNull('action_key')->whereNotIn('action_key',$actions)->count());
        $sources=[];foreach($actions as $action){$d=$registry->definition($action);$sources[$d['table']][]=$action;}
        foreach($sources as $table=>$keys){
            if(!Schema::hasTable($table)){$errors[]='Missing registered source table '.$table;continue;}
            $check($table.' pending approval source mismatch',DB::table('approval_requests as a')->where('a.approval_status','Pending')->whereIn('a.action_key',$keys)->where(fn($q)=>$q->where('a.subject_table','!=',$table)->orWhereNotExists(fn($s)=>$s->selectRaw('1')->from($table.' as d')->whereColumn('d.business_id','a.business_id')->whereColumn('d.id','a.subject_id')))->count());
        }
        $review('Pending legacy replay requests for businesses with historical multiple branches',DB::table('approval_deferred_actions as d')->where('d.approval_status','Pending')->whereRaw('(SELECT COUNT(*) FROM branches x WHERE x.business_id=d.business_id AND x.approval_status=?) > 1',['Approved'])->count());
        // Historical unallocated transactions are legitimate and must not be assigned by guesswork.
        $counts['Historical/shared journals without branch']=DB::table('journals')->whereNull('branch_id')->count();
        $counts['Historical orders without branch']=DB::table('orders')->whereNull('branch_id')->count();
        return compact('errors','warnings','counts');
    }
}
