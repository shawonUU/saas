<?php
namespace App\Services\Public\Business\Admin\Configurations\Products;

use App\Models\Business;
use App\Models\Configurations\Variant;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Approved local selling overrides; never change the shared catalog or costing. */
final class BranchCatalogPricing
{
    public function branch(Business $b,?int $id): int
    {
        $access=app(BranchAccess::class);$id=$id??(int)$access->ensureDefault($b)->id;
        abort_unless($access->active($b)->whereKey($id)->exists(),403,'Invalid branch.');return $id;
    }
    public function overrides(Business $b,int $branch,array $ids)
    {
        $this->branch($b,$branch);
        return DB::table('branch_variant_settings')->where('business_id',$b->id)->where('branch_id',$branch)->whereIn('variant_id',$ids)->get()->keyBy('variant_id');
    }
    public function effective(Variant $variant,?object $row): array
    {
        return ['available'=>$row===null||((bool)$row->is_available),'price'=>number_format((float)($row?->selling_price??$variant->price),2,'.','')];
    }
    public function price(Business $b,Variant $v,?int $branch=null): float
    {
        abort_unless((int)$v->business_id===(int)$b->id,403);
        $branch=$this->branch($b,$branch);$effective=$this->effective($v,$this->overrides($b,$branch,[(int)$v->id])->get($v->id));
        if(!$effective['available'])throw ValidationException::withMessages(['items'=>'Product is unavailable for sale in this branch: '.$v->sku]);
        return (float)$effective['price'];
    }
    /** Presentation only: cloned models cannot change catalog data through this method. */
    public function visible(Business $b,int $branch,$variants)
    {
        $rows=$this->overrides($b,$branch,$variants->pluck('id')->all());
        return $variants->filter(fn($v)=>$this->effective($v,$rows->get($v->id))['available'])->map(function($v)use($rows){$copy=clone $v;$copy->setAttribute('price',$this->effective($v,$rows->get($v->id))['price']);return $copy;})->values();
    }
    public function assertLegacySale(Business $b,array $items): void
    {
        $branch=$this->branch($b,null);
        if($this->overrides($b,$branch,array_column($items,'variant_id'))->isNotEmpty())throw ValidationException::withMessages(['approval'=>'Use the branch-aware Sales Order or Retail POS to sell variants with local overrides.']);
    }
}
