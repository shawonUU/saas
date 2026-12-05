<?php
namespace App\Services\Public\Business\Admin\Configurations\Ingredients;

use App\Models\Business;
use App\Models\Configurations\{Product,Variant,RecipeItem};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class IngredientChangeService
{
    private function fail(string $message): never {throw ValidationException::withMessages(['product_id'=>$message]);}
    private function product(Business $b,int $id): Product {return Product::where('business_id',$b->id)->lockForUpdate()->findOrFail($id);}
    private function values(Business $b,Product $p): array {return ['name'=>$p->name,'sku'=>$p->sku,'is_ingredient'=>(bool)$p->is_ingredient,'track_stock'=>(bool)$p->track_stock,'is_active'=>(bool)$p->is_active,'approval_status'=>$p->approval_status,'variants'=>Variant::where('business_id',$b->id)->where('product_id',$p->id)->whereNull('deleted_at')->orderBy('id')->pluck('id')->map(fn($id)=>(int)$id)->all()];}
    private function check(Business $b,Product $p,string $op): void {
        if(!in_array($op,['create','delete'],true))$this->fail('Invalid ingredient action.');
        if(DB::table('catalog_change_requests')->where('business_id',$b->id)->where('scope','products')->where('operation','create')->where('record_id',$p->id)->where('approval_status','!=','Approved')->exists())$this->fail('Product is not approved.');
        $ids=Variant::where('business_id',$b->id)->where('product_id',$p->id)->whereNull('deleted_at')->pluck('id');
        $recipe=RecipeItem::where('business_id',$b->id)->whereNull('deleted_at')->where('approval_status','Approved')->where('is_active',true);
        if($op==='create'){
            if(!$p->is_active||!$p->track_stock||$p->is_ingredient||$ids->isEmpty())$this->fail('Select an active stock-tracked product that is not already an ingredient.');
            if($recipe->whereIn('food_variant_id',$ids)->exists())$this->fail('Product already has a recipe.');
            if(DB::table('order_items as items')->join('orders','orders.id','=','items.order_id')->where('items.business_id',$b->id)->where('orders.business_id',$b->id)->where('orders.status','draft')->whereIn('items.variant_id',$ids)->exists())$this->fail('Close existing draft orders before assigning this ingredient.');
        }else{
            if(!$p->is_ingredient)$this->fail('Product is not an ingredient.');
            if($recipe->whereIn('ingredient_variant_id',$ids)->exists())$this->fail('Ingredient is used in a recipe.');
        }
    }
    public function prepare(Business $b,string $operation,array $data,?int $id): array {
        if($operation==='create')$id=(int)($data['product_id']??0);
        $p=$this->product($b,(int)$id);$this->check($b,$p,$operation);$before=$this->values($b,$p);
        return ['id'=>$p->id,'key'=>'product:'.$p->id,'before'=>$before,'after'=>['is_ingredient'=>$operation==='create'],'target'=>$before];
    }
    public function target(Business $b,object $d): array {return $this->values($b,$this->product($b,(int)$d->record_id));}
    public function validate(Business $b,object $d,array $after): void {
        $this->check($b,$this->product($b,(int)$d->record_id),$d->operation);
        if(($after['is_ingredient']??null)!==($d->operation==='create'))$this->fail('Ingredient revision is invalid.');
    }
    public function total(array $after): int {return 0;}
    public function apply(Business $b,object $d,array $after,int $actor): int {
        \App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService::assertExecuting($b,$d,$after,'ingredients');$p=$this->product($b,(int)$d->record_id);$p->update(['is_ingredient'=>$after['is_ingredient']]);return (int)$p->id;}
    public function reject(Business $b,object $d,string $decision): void {}
}
