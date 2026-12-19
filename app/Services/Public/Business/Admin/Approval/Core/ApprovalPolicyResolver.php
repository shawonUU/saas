<?php
namespace App\Services\Public\Business\Admin\Approval\Core;

use App\Models\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Policy fields are allowlisted, taken only from validated document snapshots. */
final class ApprovalPolicyResolver
{
    public function fields(string $action): array
    {
        $r=ApprovalActionRegistry::class;
        $amount=[$r::PO,$r::GRN,$r::PO_RECEIVE,$r::TRANSFER,$r::STOCK_IN,$r::ADJUSTMENT,$r::WASTAGE,$r::PRODUCTION,$r::EXPENSE,$r::MANUAL_JOURNAL,$r::BANK_TRANSFER,$r::VENDOR_PAYMENT,$r::CUSTOMER_COLLECTION,$r::SALE,$r::RETAIL_SALE,$r::SALE_RETURN,$r::SALE_CANCEL,$r::SALE_REFUND,$r::RESTAURANT_BILL,$r::ONLINE_ORDER,$r::ONLINE_RETURN,$r::ONLINE_CANCEL,$r::GATEWAY_SETTLEMENT];
        $fields=in_array($action,$amount,true)?['min_total','max_total']:[];
        if($action===$r::TRANSFER)$fields=array_merge($fields,['from_warehouse_id','to_warehouse_id','from_branch_id','to_branch_id']);
        if(in_array($action,[$r::STOCK_IN,$r::ADJUSTMENT,$r::WASTAGE,$r::PRODUCTION,$r::PO,$r::GRN,$r::PO_RECEIVE,$r::SALE,$r::RETAIL_SALE,$r::RESTAURANT_BILL,$r::SALE_RETURN,$r::SALE_CANCEL,$r::SALE_REFUND,$r::CUSTOMER_COLLECTION,$r::VENDOR_PAYMENT,$r::ONLINE_ORDER,$r::ONLINE_RETURN,$r::ONLINE_CANCEL,$r::FULFILLMENT,$r::LOGISTICS_DELIVERY,$r::GATEWAY_SETTLEMENT],true))$fields=array_merge($fields,['warehouse_id','branch_id']);
        if(in_array($action,[$r::EXPENSE,$r::MANUAL_JOURNAL,$r::BANK_TRANSFER,$r::POS_SETTINGS,$r::BRANCH_CATALOG,$r::EMPLOYEE,$r::ATTENDANCE],true)||isset(\App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch::MASTER_ACTIONS[$action]))$fields[]='branch_id';
        if(str_starts_with($action,'configurations.')||$action==='ecommerce.online-marketing.campaigns.change'||$action===$r::EMPLOYEE)$fields[]='operation';
        return $fields;
    }
    public function normalize(Business $business,string $action,array $input): array
    {
        $out=[];
        foreach($input as $field=>$value){
            if($value===null||$value==='')continue;
            if(!in_array($field,$this->fields($action),true))$this->fail('Condition is unsupported for this action: '.$field);
            if(in_array($field,['min_total','max_total'],true)){
                if(!is_scalar($value)||!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',(string)$value))$this->fail('Amount must be a non-negative decimal (up to 12 whole digits).');
                $out[$field]=$this->minor($value);
            } elseif($field==='operation'){
                if(!in_array($value,['create','update','delete'],true))$this->fail('Invalid operation condition.');$out[$field]=$value;
            } elseif(in_array($field,['branch_id','from_branch_id','to_branch_id'],true)){
                if(!is_scalar($value)||!ctype_digit((string)$value)||(int)$value<1||!DB::table('branches')->where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->where('id',(int)$value)->exists())$this->fail('Invalid or foreign branch.');
                $out[$field]=(int)$value;
            } else {
                if(!is_scalar($value)||!ctype_digit((string)$value)||(int)$value<1||!DB::table('warehouses')->where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->where('id',(int)$value)->exists())$this->fail('Invalid or foreign warehouse.');
                $out[$field]=(int)$value;
            }
        }
        if(isset($out['min_total'],$out['max_total'])&&$out['min_total']>=$out['max_total'])$this->fail('Maximum amount must be greater than minimum (exclusive upper limit).');
        ksort($out);return $out;
    }
    private function minor(mixed $value): int
    {
        if(!is_scalar($value)||!preg_match('/^-?\d{1,13}(?:\.\d{1,2})?$/D',(string)$value))$this->fail('Cannot evaluate amount from this document.');
        $s=(string)$value;$negative=str_starts_with($s,'-');$p=explode('.',ltrim($s,'-'));$minor=(int)$p[0]*100+(int)str_pad($p[1]??'',2,'0');return $negative?-$minor:$minor;
    }
    public function matches(string $action,array $rules,array $snapshot): bool
    {
        $matches=true;
        foreach($rules as $field=>$value){
            if(!in_array($field,$this->fields($action),true))$this->fail('Invalid stored approval condition: '.$field);
            if(in_array($field,['min_total','max_total'],true)){
                if(!array_key_exists('total',$snapshot)||!is_int($value)||$value<0)$this->fail('Cannot evaluate the configured amount condition.');
                $n=$this->minor($snapshot['total']);$matches=$matches&&($field==='min_total'?$n>=$value:$n<$value);
            } else {
                $actual=$field==='operation'?($snapshot['master_data']['operation']??$snapshot['catalog_change']['operation']??null):($snapshot[$field]??null);
                if($actual===null){
                    // Explicit shared finance allocation is not a missing branch; it cannot match a branch-specific rule.
                    if($field==='branch_id'&&array_key_exists('branch_id',$snapshot)&&in_array($action,[ApprovalActionRegistry::MANUAL_JOURNAL,ApprovalActionRegistry::BANK_TRANSFER],true)){$matches=false;continue;}
                    $this->fail('Required condition data is missing: '.$field);
                }
                $matches=$matches&&((string)$actual===(string)$value);
            }
        }
        return $matches;
    }
    public function specific(Business $business,string $action,array $scope,?array $snapshot): ?object
    {
        if($snapshot!==null){foreach(['warehouse_id'=>'branch_id','from_warehouse_id'=>'from_branch_id','to_warehouse_id'=>'to_branch_id'] as $warehouse=>$branch){
            if(isset($snapshot[$warehouse])&&in_array($branch,$this->fields($action),true)&&\Illuminate\Support\Facades\Schema::hasColumn('warehouses','branch_id'))$snapshot[$branch]=DB::table('warehouses')->where('business_id',$business->id)->where('id',(int)$snapshot[$warehouse])->value('branch_id');
        }}
        $rows=DB::table('approval_workflows')->where('business_id',$business->id)->where('is_enabled',true)->where('action_key',$action)->where('module_id',$scope['module_id'])->where('menu_id',$scope['menu_id']);
        $scope['child_menu_id']===null?$rows->whereNull('child_menu_id'):$rows->where('child_menu_id',$scope['child_menu_id']);
        // Null snapshot is a conservative discovery: callers must not post before full evaluation.
        $matches=$rows->orderByDesc('priority')->orderBy('id')->get()->filter(function($row)use($action,$snapshot){
            if($snapshot===null)return true;
            $rules=json_decode($row->conditions??'[]',true,512,JSON_THROW_ON_ERROR);
            if(!is_array($rules))$this->fail('Invalid approval policy.');return $this->matches($action,$rules,$snapshot);
        })->values();
        if($snapshot!==null&&$matches->count()>1&&(int)$matches[0]->priority===(int)$matches[1]->priority)$this->fail('Overlapping approval rules share the highest priority. Correct their conditions or priorities.');
        return $matches->first();
    }
    private function fail(string $message): never {throw ValidationException::withMessages(['approval'=>$message]);}
}
