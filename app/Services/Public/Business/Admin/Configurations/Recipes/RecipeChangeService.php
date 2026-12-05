<?php
namespace App\Services\Public\Business\Admin\Configurations\Recipes;

use App\Models\Business;
use App\Models\Configurations\{Product,Variant,RecipeItem};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Recipe changes are saved in catalog_change_requests until they are approved. */
final class RecipeChangeService
{
    private function fail(string $message): never {throw ValidationException::withMessages(['recipe'=>$message]);}
    private function row(Business $b,int $id): RecipeItem {return RecipeItem::where('business_id',$b->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);}
    private function values(RecipeItem $row): array {return ['food_variant_id'=>(int)$row->food_variant_id,'ingredient_variant_id'=>(int)$row->ingredient_variant_id,'quantity'=>number_format((float)$row->quantity,3,'.',''),'is_active'=>(bool)$row->is_active,'approval_status'=>$row->approval_status];}
    private function data(array $input): array {return Validator::make($input,['food_variant_id'=>'required|integer','ingredient_variant_id'=>'required|integer','quantity'=>'required|numeric|min:0.001|max:99999999|decimal:0,3'])->validate();}
    private function check(Business $b,array $data,?int $id): void {
        $food=Variant::where('business_id',$b->id)->whereNull('deleted_at')->where('is_active',true)->lockForUpdate()->findOrFail($data['food_variant_id']);
        $ingredient=Variant::where('business_id',$b->id)->whereNull('deleted_at')->where('is_active',true)->lockForUpdate()->findOrFail($data['ingredient_variant_id']);
        $products=Product::where('business_id',$b->id)->where('is_active',true)->whereIn('id',[$food->product_id,$ingredient->product_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if($products->count()!==2||$products[$food->product_id]->is_ingredient||!$products[$ingredient->product_id]->is_ingredient||!$products[$ingredient->product_id]->track_stock)$this->fail('Invalid ingredient assignment.');
        if(RecipeItem::where('business_id',$b->id)->where('food_variant_id',$food->id)->where('ingredient_variant_id',$ingredient->id)->when($id,fn($q)=>$q->where('id','!=',$id))->exists())$this->fail('Ingredient already exists in this recipe.');
    }
    public function prepare(Business $b,string $operation,array $input,?int $id): array {
        if(($operation==='create')!==($id===null))$this->fail('Invalid recipe action.');
        $row=$id?$this->row($b,$id):null;$before=$row?$this->values($row):[];
        $after=$operation==='delete'?[]:$this->data($input);
        if($operation!=='delete')$this->check($b,$after,$id);
        // Serialize concurrent edits and deletes of a row. New recipe pairs are reserved until decision.
        $key=$id?'recipe:'.$id:'recipe-pair:'.$after['food_variant_id'].':'.$after['ingredient_variant_id'];
        return ['id'=>$id,'key'=>$key,'before'=>$before,'after'=>$after,'target'=>$before];
    }
    public function target(Business $b,object $d): array {return $d->record_id?$this->values($this->row($b,(int)$d->record_id)):[];}
    public function validate(Business $b,object $d,array $after): void {
        if($d->operation==='delete'){$this->row($b,(int)$d->record_id);return;}
        $this->check($b,$this->data($after),$d->record_id?(int)$d->record_id:null);
    }
    public function total(array $after): int {return 0;}
    public function apply(Business $b,object $d,array $after,int $actor): int {
        \App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService::assertExecuting($b,$d,$after,'recipes');
        if($d->operation==='delete'){$row=$this->row($b,(int)$d->record_id);$row->delete();return (int)$d->record_id;}
        $fields=$this->data($after)+['approval_status'=>'Approved','is_active'=>true,'approved_by'=>$actor,'approved_at'=>now()];
        if($d->operation==='update'){$row=$this->row($b,(int)$d->record_id);$row->update($fields);}else $row=RecipeItem::create($fields+['business_id'=>$b->id]);
        return (int)$row->id;
    }
    public function reject(Business $b,object $d,string $decision): void {}
}
