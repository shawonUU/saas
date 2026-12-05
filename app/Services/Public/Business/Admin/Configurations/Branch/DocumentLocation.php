<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Models\{Business,BusinessUser};
use App\Models\Configurations\Warehouse;
use Illuminate\Validation\ValidationException;

/** Resolve a location at submission, never at approval or posting time. */
final class DocumentLocation
{
    public function __construct(private BranchAccess $access) {}
    public function currentId(Business $business): int
    {
        return (int)($this->access->current($business)?->id ?? $this->access->ensureDefault($business)->id);
    }
    public function choices(Business $business,BusinessUser $actor)
    {
        $id=$this->currentId($business);
        abort_unless($this->access->allowed($business,$actor)->contains('id',$id),403);
        return $this->access->warehouses($business,$actor,false)->where('branch_id',$id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->orderByDesc('is_default')->orderBy('id');
    }
    public function choose(Business $business,BusinessUser $actor,?int $warehouseId): Warehouse
    {
        $choices=$this->choices($business,$actor);
        if($warehouseId){$row=$choices->whereKey($warehouseId)->first();}
        else {
            // Preserve the legacy MAIN warehouse for integrations without an explicit location.
            // An HTTP workspace or service caller in a secondary branch must choose a warehouse.
            $row=(clone $choices)->where('code','MAIN')->first();
            if(!$row && $choices->count()===1)$row=$choices->first();
        }
        if(!$row)throw ValidationException::withMessages(['warehouse_id'=>'Select an active, approved warehouse in the current branch.']);
        return $row;
    }
    public function verify(Business $business,int $branchId,int $warehouseId): Warehouse
    {
        if(!$this->access->active($business)->whereKey($branchId)->exists())throw ValidationException::withMessages(['branch_id'=>'Document branch is no longer available.']);
        $warehouse=Warehouse::where('business_id',$business->id)->where('branch_id',$branchId)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->lockForUpdate()->find($warehouseId);
        if(!$warehouse)throw ValidationException::withMessages(['warehouse_id'=>'Document warehouse is no longer available.']);
        return $warehouse;
    }
    public function selectedBranch(Business $business,BusinessUser $actor): int
    {
        $id=$this->currentId($business);
        abort_unless($this->access->allowed($business,$actor)->contains('id',$id),403);
        return $id;
    }
    public function scope($query,Business $business,BusinessUser $actor)
    {
        $id=$this->currentId($business);
        abort_unless($this->access->allowed($business,$actor)->contains('id',$id),403);
        return $query->where('business_id',$business->id)->where('branch_id',$id);
    }
    public function assertCurrent(Business $business,BusinessUser $actor,object $document): void
    {
        abort_unless((int)$document->business_id===(int)$business->id&&(int)$document->branch_id===$this->currentId($business)&&$this->access->allowed($business,$actor)->contains('id',(int)$document->branch_id),403);
    }
}
