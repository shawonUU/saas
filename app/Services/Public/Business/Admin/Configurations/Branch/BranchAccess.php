<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Models\{Business,BusinessUser};
use App\Models\Configurations\Warehouse;
use App\Models\Public\Business\Admin\Configurations\Branch\Branch;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

/** Branch scope is derived from persistent tenant membership; a session is only a selection. */
final class BranchAccess
{
    public const INVENTORY=[Actions::STOCK_IN=>'stock_in_receipts',Actions::TRANSFER=>'stock_transfers',Actions::ADJUSTMENT=>'stock_adjustments',Actions::WASTAGE=>'restaurant_wastages',Actions::PRODUCTION=>'restaurant_productions',Actions::PO=>'purchase_orders',Actions::GRN=>'purchases',Actions::PO_RECEIVE=>'purchases'];
    public const BRANCH_DOCUMENTS=[Actions::ATTENDANCE=>'hr_attendances',Actions::BRANCH_CATALOG=>'branch_variant_requests',Actions::POS_SETTINGS=>'branch_pos_setting_requests',Actions::EXPENSE=>'expenses',Actions::SALE=>'orders',Actions::RETAIL_SALE=>'orders',Actions::RESTAURANT_BILL=>'orders',Actions::SALE_RETURN=>'returns',Actions::SALE_CANCEL=>'sales_action_requests',Actions::SALE_REFUND=>'sales_action_requests',Actions::CUSTOMER_COLLECTION=>'finance_payment_requests',Actions::VENDOR_PAYMENT=>'finance_payment_requests',Actions::ONLINE_ORDER=>'orders',Actions::ONLINE_RETURN=>'returns',Actions::ONLINE_CANCEL=>'sales_action_requests',Actions::FULFILLMENT=>'delivery_change_requests',Actions::LOGISTICS_DELIVERY=>'delivery_change_requests',Actions::GATEWAY_SETTLEMENT=>'gateway_settlement_requests'];
    public const SALES_LOCATED=[Actions::SALE,Actions::RETAIL_SALE,Actions::RESTAURANT_BILL,Actions::SALE_RETURN,Actions::SALE_CANCEL,Actions::SALE_REFUND,Actions::CUSTOMER_COLLECTION,Actions::VENDOR_PAYMENT,Actions::ONLINE_ORDER,Actions::ONLINE_RETURN,Actions::ONLINE_CANCEL,Actions::FULFILLMENT,Actions::LOGISTICS_DELIVERY,Actions::GATEWAY_SETTLEMENT];
    public function scopedAction(?string $action): bool {return isset(self::INVENTORY[$action??''])||isset(self::BRANCH_DOCUMENTS[$action??''])||isset(RestaurantBranch::MASTER_ACTIONS[$action??'']);}
    public function ready(): bool {return Schema::hasTable('branches')&&Schema::hasTable('business_user_branches')&&Schema::hasTable('branch_access_requests')&&Schema::hasColumn('warehouses','branch_id')&&Schema::hasColumn('business_users','all_branches');}
    public function ensureDefault(Business $business): Branch
    {
        abort_unless($this->ready(),503,'Run the branch migration first.');
        $found=Branch::where('business_id',$business->id)->where('default_key',1)->first();
        if($found)return $found;
        return DB::transaction(function()use($business){
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            return Branch::firstOrCreate(['business_id'=>$business->id,'default_key'=>1],['code'=>'MAIN','name'=>'Main Branch','name_bn'=>'প্রধান শাখা','is_default'=>true,'approval_status'=>'Approved','is_active'=>true]);
        });
    }
    public function active(Business $business){return Branch::where('business_id',$business->id)->where('is_active',true)->where('approval_status','Approved');}
    /** Previously approved (including archived/deleted) branches still own historical data. */
    public function multiple(Business $business): bool
    {
        return DB::table('branches')->where('business_id',$business->id)->where('approval_status','Approved')->count()>1;
    }
    public function global(Business $business,BusinessUser $actor): bool
    {
        if((int)$actor->business_id!==(int)$business->id)return false;
        $fresh=BusinessUser::with('role')->where('business_id',$business->id)->where('is_active',true)->where('approval_status','Approved')->find($actor->id);
        return $fresh!==null&&($fresh->isOwnerOf($business)||(bool)$fresh->all_branches);
    }
    public function allowed(Business $business,BusinessUser $actor)
    {
        abort_unless((int)$actor->business_id===(int)$business->id&&BusinessUser::where('business_id',$business->id)->where('is_active',true)->where('approval_status','Approved')->whereKey($actor->id)->exists(),403);
        $query=$this->active($business);
        if(!$this->global($business,$actor))$query->whereIn('id',DB::table('business_user_branches')->where('business_id',$business->id)->where('business_user_id',$actor->id)->select('branch_id'));
        return $query->orderByDesc('is_default')->orderBy('id')->get();
    }
    public function assignDefault(BusinessUser $user): void
    {
        if(!$this->ready())return;
        $business=Business::findOrFail($user->business_id);$branch=$this->ensureDefault($business);
        DB::table('business_user_branches')->insertOrIgnore(['business_id'=>$business->id,'business_user_id'=>$user->id,'branch_id'=>$branch->id,'created_at'=>now(),'updated_at'=>now()]);
    }
    /** HR primary branch is only a preference; never grants branch membership. */
    public function employeePreference(Business $business,BusinessUser $actor): ?int
    {
        if((int)$actor->business_id!==(int)$business->id||!Schema::hasTable('hr_employees')||!Schema::hasTable('hr_employee_branches'))return null;
        $id=DB::table('hr_employees')->where('business_id',$business->id)->where('business_user_id',$actor->id)->where('approval_status','Approved')->where('is_active',true)->value('primary_branch_id');
        return $id!==null?(int)$id:null;
    }
    public function sessionKey(Business $business,BusinessUser $user): string {return 'branch_context.'.$business->id.'.'.$user->id;}
    public function current(Business $business): ?Branch
    {
        $branch=request()->attributes->get('current_branch');return $branch instanceof Branch&&(int)$branch->business_id===(int)$business->id?$branch:null;
    }
    public function warehouses(Business $business,BusinessUser $actor,bool $currentOnly=true)
    {
        $ids=$this->allowed($business,$actor)->pluck('id')->all();$current=$this->current($business);
        if($currentOnly&&$current)$ids=array_values(array_intersect($ids,[(int)$current->id]));
        return Warehouse::where('business_id',$business->id)->whereIn('branch_id',$ids);
    }
    public function warehouseIds(Business $business,BusinessUser $actor,bool $currentOnly=true): array {return $this->warehouses($business,$actor,$currentOnly)->pluck('id')->map(fn($id)=>(int)$id)->all();}
    public function assertBusinessWide(Business $business,BusinessUser $actor): void
    {
        if($this->ready()&&$this->multiple($business))abort_unless($this->global($business,$actor),403,'Business-wide access is required for this feature until branch migration is complete.');
    }
    public function assertSubject(Business $business,BusinessUser $actor,?string $action,int $id,bool $submission=false): void
    {
        if(!$this->ready())return;
        if($action===Actions::EMPLOYEE){
            abort_unless($this->global($business,$actor),403,'Business-wide HR access is required for employee revisions.');
            abort_unless(DB::table('hr_employee_requests')->where('business_id',$business->id)->where('id',$id)->exists(),404);return;
        }
        if(isset(RestaurantBranch::MASTER_ACTIONS[$action??''])){
            $slug=$action==='configurations.dining-areas.change'?'dining-areas':'tables';
            $doc=DB::table('master_data_requests')->where('business_id',$business->id)->where('master_slug',$slug)->where('id',$id)->first();abort_unless($doc,404);
            $target=DB::table(RestaurantBranch::MASTER_ACTIONS[$action])->where('business_id',$business->id)->where('id',$doc->record_id)->first();abort_unless($target,404);
            abort_unless($this->allowed($business,$actor)->contains('id',(int)$target->branch_id),403,'Dining document branch is not assigned.');
            if($submission)app(DocumentLocation::class)->assertCurrent($business,$actor,$target);
            return;
        }
        if(isset(self::BRANCH_DOCUMENTS[$action??''])){
            $doc=DB::table(self::BRANCH_DOCUMENTS[$action])->where('business_id',$business->id)->where('id',$id)->first();abort_unless($doc,404);
            if(in_array($action,self::SALES_LOCATED,true)){
                // Reject half-located rows even in a single-branch workspace.
                app(SalesLocation::class)->identity($business,$doc);
                if($doc->branch_id===null){
                    $this->assertBusinessWide($business,$actor);
                    if($submission)abort_unless(app(SalesLocation::class)->legacyVisible($business,$actor),403,'Legacy document is available only in the primary workspace.');
                    return;
                }
            }
            abort_unless($this->allowed($business,$actor)->contains('id',(int)$doc->branch_id),403,'Document branch is not assigned to this user.');
            if($submission)app(DocumentLocation::class)->assertCurrent($business,$actor,$doc);
            return;
        }
        if(in_array($action,[Actions::MANUAL_JOURNAL,Actions::BANK_TRANSFER],true)){
            $table=$action===Actions::MANUAL_JOURNAL?'manual_journals':'cash_transfers';
            $doc=DB::table($table)->where('business_id',$business->id)->where('id',$id)->whereNull('deleted_at')->first();abort_unless($doc,404);
            app(\App\Services\Public\Business\Admin\Finance\CentralFinanceLocation::class)->authorize($business,$actor,$doc,$submission);return;
        }
        if(!isset(self::INVENTORY[$action??''])){$this->assertBusinessWide($business,$actor);return;}
        $record=DB::table(self::INVENTORY[$action])->where('business_id',$business->id)->where('id',$id)->first();abort_unless($record,404);
        $ids=$action===Actions::TRANSFER?[(int)$record->from_warehouse_id,(int)$record->to_warehouse_id]:[(int)$record->warehouse_id];
        if($action===Actions::PRODUCTION){
            $warehouse=Warehouse::where('business_id',$business->id)->findOrFail($ids[0]);
            app(DocumentLocation::class)->verify($business,(int)$warehouse->branch_id,$ids[0]);
        }
        if(in_array($action,[Actions::STOCK_IN,Actions::PO,Actions::GRN,Actions::PO_RECEIVE],true))app(DocumentLocation::class)->verify($business,(int)$record->branch_id,(int)$record->warehouse_id);
        $allowed=$this->warehouseIds($business,$actor,false);
        abort_unless(!array_diff($ids,$allowed),403,'You do not have access to every warehouse in this document.');
        if($submission&&$this->current($business))abort_unless(in_array($ids[0],$this->warehouseIds($business,$actor,true),true),403,'The source warehouse is outside the selected branch.');
    }
    public function scopeApprovals($query,Business $business,BusinessUser $actor)
    {
        if(!$this->ready()||$this->global($business,$actor))return $query;
        // Central HR changes are not visible to a user without business-wide access, even with one branch.
        $query->where(fn($q)=>$q->whereNull('approval_requests.action_key')->orWhere('approval_requests.action_key','!=',Actions::EMPLOYEE));
        if(!$this->multiple($business))return $query;
        $ids=$this->warehouseIds($business,$actor,false);$branchIds=$this->allowed($business,$actor)->pluck('id')->all();
        return $query->where(function($q)use($business,$ids,$branchIds){
            foreach(RestaurantBranch::MASTER_ACTIONS as $action=>$table){
                $slug=$action==='configurations.dining-areas.change'?'dining-areas':'tables';
                $q->orWhere(fn($x)=>$x->where('approval_requests.action_key',$action)->where('approval_requests.subject_table','master_data_requests')->whereIn('approval_requests.subject_id',DB::table('master_data_requests')->where('business_id',$business->id)->where('master_slug',$slug)->whereIn('record_id',DB::table($table)->where('business_id',$business->id)->whereIn('branch_id',$branchIds)->select('id'))->select('id')));
            }
            foreach(self::BRANCH_DOCUMENTS as $action=>$table)$q->orWhere(function($x)use($action,$table,$business,$branchIds,$ids){
                $docs=DB::table($table.' as d')->where('d.business_id',$business->id)->whereIn('d.branch_id',$branchIds);
                if(in_array($action,self::SALES_LOCATED,true))$docs->whereIn('d.warehouse_id',$ids)->whereExists(fn($w)=>$w->selectRaw('1')->from('warehouses as w')->whereColumn('w.id','d.warehouse_id')->whereColumn('w.business_id','d.business_id')->whereColumn('w.branch_id','d.branch_id'));
                $x->where('approval_requests.action_key',$action)->where('approval_requests.subject_table',$table)->whereIn('approval_requests.subject_id',$docs->select('d.id'));
            });
            foreach(self::INVENTORY as $action=>$table)$q->orWhere(function($x)use($business,$ids,$action,$table){
                $x->where('approval_requests.action_key',$action)->where('approval_requests.subject_table',$table)->whereIn('approval_requests.subject_id',DB::table($table)->where('business_id',$business->id)->when($action===Actions::TRANSFER,fn($s)=>$s->whereIn('from_warehouse_id',$ids)->whereIn('to_warehouse_id',$ids),fn($s)=>$s->whereIn('warehouse_id',$ids))->select('id'));
            });
        });
    }
    /** Filter presentation only. Never use this reduced tree for permission or approval resolution. */
    public function visibleNavigation(Business $business,BusinessUser $actor,$modules)
    {
        if(!$this->ready()||!$this->multiple($business))return $modules;
        $global=$this->global($business,$actor);$current=$this->current($business);
        if($global&&$current?->is_default)return $modules;
        $map=['inventory'=>['stock-in'=>[],'po-receive'=>[],'stock'=>['stock-report','stock-ledger','low-stock'],'movements'=>['stock-transfer','stock-adjustment','wastage','ingredient-consumption']],'approval'=>['pending-approvals'=>[]],'purchase'=>['purchase-orders'=>[],'receiving'=>[]],'finance'=>['expenses'=>['expense-list','new-expense'],'receivables'=>['customer-dues','collections'],'payables'=>['vendor-payments']],'restaurant'=>['production'=>[],'dining'=>['table-map','reservations'],'kitchen-display'=>['kitchen-tickets']],'configurations'=>['products'=>[],'dining-areas'=>[],'tables'=>[]],'sales'=>['orders'=>[],'retail-pos'=>[],'restaurant-pos'=>[],'returns'=>[],'reports'=>['sales-summary']]];
        $map['sales']['create-order']=[];$map['sales']['online-orders']=[];
        $map['ecommerce']=['online-orders'=>['online-order-list','fulfillment','return-requests']];
        $map['logistics']=['delivery'=>['delivery-list'],'cod'=>['cod-collection'],'reports'=>['delivery-report']];
        $map['finance']['banking']=['bank-reconciliation'];
        $map['sales']['settings']=['pos-settings'];$map['restaurant']['reports']=['food-cost-report'];$map['finance']['payables'][]='vendor-bills';$map['finance']['ledger']=['journal-entries','general-ledger'];$map['finance']['financial-reports']=['trial-balance','profit-loss','cash-flow'];
        if($global){$map['finance']['banking'][]='bank-transfers';$map['finance']['financial-reports'][]='balance-sheet';}
        if($global){$map['configurations']+=['branch'=>[],'warehouse'=>[]];$map['approval']['approval-workflows']=[];$map['settings']=['locations'=>['warehouses'],'subscription'=>[]];}
        $map['settings']['business']=['business-date'];
        $map['settings']['notifications'] = ['my-notifications'];
        if ($global) {
            $map['settings']['notifications'][] = 'notification-management';
        }
        if($global)$map['settings']['audit']=['activity-logs'];
        $map['hr']=['employees'=>['employee-list'],'attendance'=>['daily-attendance']];
        return $modules->map(function($module)use($map){
            $menus=$map[$module->slug]??[];if(!$menus)return null;$m=clone $module;
            $m->setRelation('menus',$module->menus->map(function($menu)use($menus){
                if(!array_key_exists($menu->slug,$menus))return null;$n=clone $menu;$children=$menus[$menu->slug];
                if($children){$n->setRelation('children',$menu->children->whereIn('slug',$children)->values());if($n->children->isEmpty())return null;}
                return $n;
            })->filter()->values());return $m->menus->isEmpty()?null:$m;
        })->filter()->values();
    }
}
