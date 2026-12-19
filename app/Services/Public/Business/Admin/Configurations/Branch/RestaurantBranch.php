<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use Illuminate\Support\Facades\{Auth,DB,Schema};
use Illuminate\Validation\ValidationException;

/** Dining and restaurant order locations are persistent; historical unallocated checks remain primary-only. */
final class RestaurantBranch
{
    public const MASTER_ACTIONS=['configurations.dining-areas.change'=>'config_dining_areas','configurations.tables.change'=>'config_dining_tables'];
    public function __construct(private BranchAccess $access,private DocumentLocation $locations) {}
    public function id(Business $business,?BusinessUser $actor=null): int
    {
        $actor??=Auth::guard('business_admin')->user();
        if($actor instanceof BusinessUser)return $this->locations->selectedBranch($business,$actor);
        // Trusted service/test calls without a workspace use the legacy primary location.
        $primary=(int)$this->access->ensureDefault($business)->id;
        $current=$this->access->current($business);
        abort_unless(!$current||(int)$current->id===$primary,403,'A secondary branch requires an authenticated business user.');
        return $primary;
    }
    public function primary(Business $business): int
    {
        $id=(int)$this->access->ensureDefault($business)->id;
        abort_unless($this->id($business)===$id,403,'Restaurant POS and kitchen billing are not migrated for this branch yet.');
        $actor=Auth::guard('business_admin')->user();
        if($actor instanceof BusinessUser)$this->access->assertBusinessWide($business,$actor);
        return $id;
    }
    public function scope($query,Business $business,?BusinessUser $actor=null)
    {
        return $query->where('business_id',$business->id)->where('branch_id',$this->id($business,$actor));
    }
    /** Old restaurant checks have no location dimension. Never show them at secondary branches. */
    public function orders($query,Business $business,int $branchId,bool $includeLegacy=true)
    {
        $primary=(int)$this->access->ensureDefault($business)->id;
        return $query->where('business_id',$business->id)->where('order_type','restaurant')
            ->where(function($q)use($branchId,$primary,$includeLegacy){
                $q->where('branch_id',$branchId);
                if($branchId===$primary)$q->orWhere(function($legacy)use($includeLegacy){$legacy->whereNull('branch_id');if(!$includeLegacy)$legacy->whereNotNull('dining_table_id');});
            })->where(function($q)use($business,$branchId){
                $q->whereNull('dining_table_id')->orWhereIn('dining_table_id',DB::table('config_dining_tables')->where('business_id',$business->id)->where('branch_id',$branchId)->select('id'));
            });
    }
    public function workspaceOrders($query,Business $business,?BusinessUser $actor=null)
    {
        $actor??=Auth::guard('business_admin')->user();
        $branch=$this->id($business,$actor instanceof BusinessUser?$actor:null);
        $q=$this->orders($query,$business,$branch);
        if($actor instanceof BusinessUser && $this->access->multiple($business) && !$this->access->global($business,$actor))$q->whereNotNull('branch_id');
        return $q;
    }
    public function warehouse(Business $business,BusinessUser $actor,?int $id=null): \App\Models\Configurations\Warehouse
    {
        // Same approved warehouse selection rules as Retail POS. The selected ID is
        // persisted on the order and cannot be changed after saving the check.
        return app(SalesLocation::class)->choose($business,$actor,$id);
    }
    public function posAvailable(Business $business,BusinessUser $actor): bool
    {
        return $this->locations->choices($business,$actor)->exists();
    }
    public function assertKitchenPolicy(Business $business): void
    {
        if(!$this->access->multiple($business))return;
        $module=DB::table('modules')->where('slug','restaurant')->whereNull('deleted_at')->value('id');
        $menu=DB::table('menus')->where('module_id',$module)->where('slug','kitchen-display')->whereNull('deleted_at')->value('id');
        $child=DB::table('child_menus')->where('menu_id',$menu)->where('slug','kitchen-tickets')->whereNull('deleted_at')->value('id');
        if($module&&$menu&&app(ApprovalScopeResolver::class)->workflow($business->id,['module_id'=>$module,'menu_id'=>$menu,'child_menu_id'=>$child]))
            throw ValidationException::withMessages(['approval'=>'Kitchen ticket status approval is still legacy; multi-branch HTTP replay is blocked.']);
    }
    public function assertReservationPolicy(Business $business): void
    {
        // Never queue a multi-branch reservation using legacy HTTP replay: the original
        // branch context is not part of a durable execution grant in that engine.
        if(!$this->access->multiple($business))return;
        $module=DB::table('modules')->where('slug','restaurant')->value('id');
        $menu=DB::table('menus')->where('module_id',$module)->where('slug','dining')->value('id');
        $child=DB::table('child_menus')->where('menu_id',$menu)->where('slug','reservations')->whereNull('deleted_at')->value('id');
        if($module&&$menu&&app(ApprovalScopeResolver::class)->workflow($business->id,['module_id'=>$module,'menu_id'=>$menu,'child_menu_id'=>$child]))
            throw ValidationException::withMessages(['approval'=>'Reservation approval is still legacy. Multi-branch reservation writes with an enabled workflow are blocked until document approval is migrated.']);
    }
    public static function attachArea(object $row): void
    {
        if(!Schema::hasColumn('config_dining_areas','branch_id'))return;
        $business=Business::findOrFail($row->business_id);
        if(!$row->branch_id)$row->branch_id=app(BranchAccess::class)->ensureDefault($business)->id;
        abort_unless(app(BranchAccess::class)->active($business)->whereKey($row->branch_id)->exists(),422,'Invalid dining branch.');
    }
    public static function attachParent(object $row,string $parent,string $key): void
    {
        if(!Schema::hasColumn($row->getTable(),'branch_id'))return;
        $branch=DB::table($parent)->where('business_id',$row->business_id)->where('id',$row->{$key})->value('branch_id');
        if(!$branch||($row->branch_id&&(int)$row->branch_id!==(int)$branch))throw ValidationException::withMessages([$key=>'Dining location must match its parent.']);
        $row->branch_id=(int)$branch;
    }
    public static function immutable(object $row): void
    {
        if(Schema::hasColumn($row->getTable(),'branch_id')&&$row->isDirty(['branch_id','business_id']))throw ValidationException::withMessages(['branch_id'=>'Dining location cannot be moved to another branch.']);
    }
}
