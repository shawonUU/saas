<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Models\{Business,BusinessUser};
use App\Models\Configurations\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** New sales use explicit locations; unmapped historical/legacy records are not guessed. */
final class SalesLocation
{
    public function __construct(private BranchAccess $access,private DocumentLocation $locations) {}
    public function choose(Business $business,BusinessUser $actor,?int $id): Warehouse
    {
        if($id)return $this->locations->choose($business,$actor,$id);
        $choices=$this->locations->choices($business,$actor);
        $row=(clone $choices)->where('code','MAIN')->first()??(clone $choices)->where('is_default',true)->first()??$choices->first();
        if(!$row)throw ValidationException::withMessages(['warehouse_id'=>'No active approved warehouse in this branch.']);
        return $row;
    }
    public function legacyVisible(Business $business,BusinessUser $actor): bool
    {
        return !$this->access->multiple($business)||($this->access->global($business,$actor)&&$this->locations->currentId($business)===(int)$this->access->ensureDefault($business)->id);
    }
    public function scope($query,Business $business,BusinessUser $actor)
    {
        $id=$this->locations->selectedBranch($business,$actor);
        return $query->where('business_id',$business->id)->where(function($q)use($id,$business,$actor){$q->where('branch_id',$id);if($this->legacyVisible($business,$actor))$q->orWhereNull('branch_id');});
    }
    public function target(Business $business,BusinessUser $actor,string $table,int $id): array
    {
        abort_unless(in_array($table,['orders','returns','purchases'],true),500);
        $row=$this->scope(DB::table($table),$business,$actor)->whereNull('deleted_at')->where('id',$id)->lockForUpdate()->first();
        abort_unless($row,404,'Document is outside your current branch.');
        return $this->identity($business,$row);
    }
    public function identity(Business $business,object $doc): array
    {
        abort_unless((int)$doc->business_id===(int)$business->id,403);
        if($doc->branch_id===null && $doc->warehouse_id===null)return ['branch_id'=>null,'warehouse_id'=>null];
        if(!$doc->branch_id||!$doc->warehouse_id)throw ValidationException::withMessages(['warehouse_id'=>'Incomplete document location.']);
        $this->locations->verify($business,(int)$doc->branch_id,(int)$doc->warehouse_id);
        return ['branch_id'=>(int)$doc->branch_id,'warehouse_id'=>(int)$doc->warehouse_id];
    }
    public function same(Business $business,object $doc,object $target): void
    {
        if($this->identity($business,$doc)!==$this->identity($business,$target))throw ValidationException::withMessages(['branch_id'=>'Source document location changed.']);
    }
    public function snapshot(object $doc): array
    {
        return $doc->branch_id===null?[]:['branch_id'=>(int)$doc->branch_id,'warehouse_id'=>(int)$doc->warehouse_id];
    }
    /** Stock/recipe postings must use the original source warehouse, not the approver session. */
    public function postingWarehouse(Business $business,string $source,?int $id): ?int
    {
        $table=match($source){'order','order_cancel'=>'orders','return'=>'returns',default=>null};
        if(!$table)return null;
        $doc=DB::table($table)->where('business_id',$business->id)->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first();
        if(!$doc)throw ValidationException::withMessages(['stock'=>'Sales source not found.']);
        $location=$this->identity($business,$doc);
        if($source==='return'){
            $order=DB::table('orders')->where('business_id',$business->id)->where('id',$doc->order_id)->lockForUpdate()->first();
            if(!$order)throw ValidationException::withMessages(['stock'=>'Original sale not found.']);
            $this->same($business,$doc,$order);
        }
        return $location['warehouse_id'];
    }
}
