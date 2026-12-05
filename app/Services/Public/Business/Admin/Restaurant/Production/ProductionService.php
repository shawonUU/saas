<?php
namespace App\Services\Public\Business\Admin\Restaurant\Production;

use App\Models\{Business,BusinessUser};
use App\Models\Configurations\{RecipeItem,Variant,Warehouse};
use App\Models\Public\Business\Admin\Restaurant\Production\Production;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Services\Public\Business\Admin\Configurations\Products\CatalogPostingGuard;
use App\Services\Public\Business\Admin\Inventory\Movements\{Inventory,InventoryDocumentService};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB,Schema};

/** Store a real batch before approval; all consumption and output occur atomically after approval. */
class ProductionService extends InventoryDocumentService
{
    protected function action(): string {return Actions::PRODUCTION;}
    protected function model(): string {return Production::class;}
    protected function ready(): void
    {
        parent::ready();
        if(!Schema::hasColumn('restaurant_productions','posting_status')||!Schema::hasColumn('restaurant_productions','request_hash'))$this->fail('Run the branch production approval migration first.');
    }
    protected function rules(): array
    {
        return ['food_variant_id'=>'required|integer|min:1','warehouse_id'=>'required|integer|min:1','quantity'=>'required|numeric|decimal:0,3|min:0.001|max:999999','notes'=>'nullable|string|max:2000'];
    }
    public function post(Business $business,array $data,BusinessUser $actor): Production
    {
        // Explicit actor is required for HTTP, jobs and imports. Do not bypass the engine.
        return $this->submit($business,$actor,$data);
    }
    public function submit(Business $business,BusinessUser $actor,array $data): Model
    {
        // Validate selected warehouse before any document lookup/creation, including retry.
        return DB::transaction(function()use($business,$actor,$data){
            $this->approval->lockBusiness($business);
            $this->approval->authorize($business,$actor,$this->action(),'create');
            $id=filter_var($data['warehouse_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$id)$this->fail('Select an approved warehouse.','warehouse_id');
            app(DocumentLocation::class)->choose($business,$actor,(int)$id);
            return parent::submit($business,$actor,$data);
        });
    }
    private function location(Business $business,int $id): Warehouse
    {
        $w=Warehouse::where('business_id',$business->id)->lockForUpdate()->findOrFail($id);
        return app(DocumentLocation::class)->verify($business,(int)$w->branch_id,$id);
    }
    private function tracked(Business $business,int $id,bool $ingredient): Variant
    {
        $variant=$this->variant($business,$id);
        $product=$variant->product()->where('business_id',$business->id)->where('is_active',true)->lockForUpdate()->first();
        if(!$product||(bool)$product->is_ingredient!==$ingredient)$this->fail('Choose active stock-tracked prepared food and recipe ingredients.','food_variant_id');
        CatalogPostingGuard::checkVariant($business,$id,'restaurant_production');
        return $variant;
    }
    /** Recalculate only from current approved recipe and tenant-scoped tracked variants. */
    private function calculate(Business $business,int $foodId,float $quantity,int $warehouse): array
    {
        $this->location($business,$warehouse);
        if(!is_finite($quantity)||$quantity<=0||$quantity>999999)$this->fail('Invalid production quantity.','quantity');
        $food=$this->tracked($business,$foodId,false);
        $recipe=RecipeItem::where('business_id',$business->id)->where('food_variant_id',$foodId)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->orderBy('ingredient_variant_id')->orderBy('id')->lockForUpdate()->get();
        if($recipe->isEmpty())$this->fail('Add an approved recipe before recording production.','food_variant_id');
        $ingredients=[];$total=0.0;$needs=[];
        foreach($recipe as $line){
            $ingredient=$this->tracked($business,(int)$line->ingredient_variant_id,true);
            if((int)$ingredient->id===$foodId)$this->fail('Food cannot be its own ingredient.','food_variant_id');
            $qty=round((float)$line->quantity*$quantity,3);$cost=round((float)$ingredient->cost,2);
            if($qty<=0||$qty>999999999999999||!is_finite($qty)||!is_finite($cost)||$cost<0)$this->fail('Invalid ingredient quantity or cost.','quantity');
            $needs[$ingredient->id]=round(($needs[$ingredient->id]??0)+$qty,3);
            $ingredients[]=['ingredient_variant_id'=>(int)$ingredient->id,'name'=>$ingredient->product->name,'name_bn'=>$ingredient->product->name_bn,'quantity'=>$qty,'unit_cost'=>$cost];
            $total+=$qty*$cost;
        }
        foreach($needs as $id=>$qty)$this->available($business,$this->tracked($business,(int)$id,true),$warehouse,$qty);
        $total=round($total,2);
        if(!is_finite($total)||$total>9999999999999999)$this->fail('Production cost is out of range.','quantity');
        return [$food,$ingredients,$total];
    }
    private function lines(array $rows): array
    {
        return array_map(fn($r)=>['variant_id'=>(int)$r['ingredient_variant_id'],'quantity'=>$this->decimal($r['quantity'],3),'cost'=>$this->decimal($r['unit_cost'],2),'total'=>$this->decimal((float)$r['quantity']*(float)$r['unit_cost'],2)],$rows);
    }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $qty=round((float)$data['quantity'],3);
        [$food,$ingredients,$total]=$this->calculate($business,(int)$data['food_variant_id'],$qty,(int)$data['warehouse_id']);
        return Production::create($identity+['food_variant_id'=>$food->id,'warehouse_id'=>(int)$data['warehouse_id'],'quantity'=>$qty,'total_cost'=>$total,'ingredients'=>$ingredients,'notes'=>$data['notes']??null,'posted_at'=>null]);
    }
    public function snapshot(Business $business,int $id): array
    {
        $doc=$this->document($business,$id);$warehouse=$this->location($business,(int)$doc->warehouse_id);
        return ['number'=>$doc->code,'warehouse_id'=>(int)$warehouse->id,'branch_id'=>(int)$warehouse->branch_id,'food_variant_id'=>(int)$doc->food_variant_id,'quantity'=>$this->decimal($doc->quantity,3),'total'=>$this->decimal($doc->total_cost,2),'notes'=>$doc->notes,'items'=>$this->lines($doc->ingredients??[])];
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        [$food,$ingredients,$total]=$this->calculate($business,(int)$document->food_variant_id,(float)$document->quantity,(int)$document->warehouse_id);
        if($this->lines($ingredients)!==$this->lines($document->ingredients??[])||$this->decimal($total,2)!==$this->decimal($document->total_cost,2))$this->fail('Recipe or ingredient cost changed. Cancel and submit a new batch.');
        if(DB::table('stock_movements')->where('business_id',$business->id)->where('source_type','restaurant_production')->where('source_id',$document->id)->exists())$this->fail('Production movements already exist. Reconcile before posting.');
    }
    protected function postDocument(Business $business,Model $document): void
    {
        $warehouse=$this->location($business,(int)$document->warehouse_id);
        $food=$this->tracked($business,(int)$document->food_variant_id,false);
        $qty=(float)$document->quantity;$total=(float)$document->total_cost;
        // Existing valuation is business-wide weighted average; do not invent a branch-specific cost ledger.
        $oldStock=max(0,(float)$food->stock);$weighted=round(($oldStock*(float)$food->cost+$total)/($oldStock+$qty),2);
        $inventory=app(Inventory::class);
        foreach($document->ingredients as $line){
            $ingredient=$this->tracked($business,(int)$line['ingredient_variant_id'],true);
            $inventory->move($business,$ingredient,-(float)$line['quantity'],'ingredient-consumption',(float)$line['unit_cost'],'restaurant_production',$document->id,$document->code,(int)$warehouse->id);
        }
        $inventory->move($business,$food,$qty,'production',round($total/$qty,2),'restaurant_production',$document->id,$document->code,(int)$warehouse->id);
        $food->refresh()->update(['cost'=>$weighted]);
    }
}
