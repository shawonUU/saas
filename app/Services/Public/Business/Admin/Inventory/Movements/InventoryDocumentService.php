<?php
namespace App\Services\Public\Business\Admin\Inventory\Movements;

use App\Models\{Business,BusinessUser};
use App\Models\Configurations\{Variant,Warehouse};
use App\Models\Inventory\WarehouseStock;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB,Schema,Validator};
use Illuminate\Validation\ValidationException;

/** Shared lifecycle for inventory documents. Subclasses own their business posting. */
abstract class InventoryDocumentService
{
    public function __construct(protected ApprovalEngine $approval) {}
    abstract protected function action(): string;
    abstract protected function model(): string;
    abstract protected function rules(): array;
    abstract protected function createDocument(Business $business,array $data,array $identity): Model;
    abstract public function snapshot(Business $business,int $id): array;
    abstract protected function validateDocument(Business $business,Model $document): void;
    abstract protected function postDocument(Business $business,Model $document): void;

    protected function ready(): void
    {
        $this->approval->ready();
        if (!Schema::hasColumn('stock_transfers','posting_status') || !Schema::hasTable('stock_adjustments') || !Schema::hasColumn('restaurant_wastages','posting_status')) $this->fail('Run the inventory document approval migration.');
    }
    protected function fail(string $message,string $field='approval'): never { throw ValidationException::withMessages([$field=>$message]); }
    public function submit(Business $business,BusinessUser $actor,array $data): Model
    {
        $this->ready();
        $data=Validator::make($data,['request_key'=>'required|uuid']+$this->rules())->validate();
        return DB::transaction(function()use($business,$actor,$data){
            $this->approval->lockBusiness($business);$this->approval->authorize($business,$actor,$this->action(),'create');
            $hash=hash('sha256',json_encode([(int)$actor->id,$data],JSON_THROW_ON_ERROR));
            $model=$this->model();
            $existing=$model::where('business_id',$business->id)->where('request_key',$data['request_key'])->lockForUpdate()->first();
            if ($existing) {
                if ($existing->request_hash!==$hash) $this->fail('Request key already used with different data.','request_key');
                app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->assertSubject($business,$actor,$this->action(),(int)$existing->id,true);
                return $existing;
            }
            $document=$this->createDocument($business,$data,['business_id'=>$business->id,'request_key'=>$data['request_key'],'request_hash'=>$hash,'approval_status'=>'Pending','posting_status'=>'not_posted']);
            $this->approval->submit($business,$actor,$this->action(),(int)$document->id);
            return $document->fresh();
        });
    }
    protected function document(Business $business,int $id): Model
    {
        $this->ready();$model=$this->model();
        return $model::where('business_id',$business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
    }
    public function validateSubmission(Business $business,int $id): void
    {
        $document=$this->document($business,$id);
        if ($document->approval_status!=='Pending' || $document->posting_status!=='not_posted') $this->fail('Document is not awaiting approval.');
        $this->validateDocument($business,$document);
    }
    public function markSubmitted(Business $business,int $id): void { $this->document($business,$id); }
    public function completeApproval(Business $business,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($business,$this->action(),$id,$actor,$decision);
        $document=$this->document($business,$id);
        if ($document->approval_status!=='Pending' || $document->posting_status!=='not_posted') $this->fail('Document is already processed.');
        if ($decision!=='Approved') { $document->update(['approval_status'=>$decision]);return; }
        $this->validateDocument($business,$document);
        $document->update(['approval_status'=>'Approved','approved_by'=>$actor,'approved_at'=>now(),'posting_status'=>'posting']);
        $this->postDocument($business,$document);
        $document->update(['posting_status'=>'posted','posted_at'=>now()]);
    }
    protected function warehouse(Business $business,int $id): Warehouse
    {
        return Warehouse::where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->lockForUpdate()->findOrFail($id);
    }
    protected function variant(Business $business,int $id): Variant
    {
        $variant=Variant::where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->lockForUpdate()->findOrFail($id);
        $product=$variant->product()->where('business_id',$business->id)->where('is_active',true)->where('track_stock',true)->lockForUpdate()->first();
        if (!$product || (float)$variant->cost<0) $this->fail('Select an active item with tracked stock.','variant_id');
        return $variant;
    }
    protected function available(Business $business,Variant $variant,int $warehouse,float $qty): void
    {
        if ($qty<=0) return;
        $row=WarehouseStock::where('business_id',$business->id)->where('warehouse_id',$warehouse)->where('variant_id',$variant->id)->lockForUpdate()->first();
        if (round((float)($row?->quantity??0)-$qty,3)<0 || round((float)$variant->stock-$qty,3)<0) $this->fail('Insufficient available stock.','stock');
    }
    protected function currentCost(Variant $variant,Model $document): float
    {
        $cost=round((float)$variant->cost,2);
        if ($cost!==round((float)$document->unit_cost,2)) $this->fail('Stock cost changed after submission. Cancel and resubmit for approval.','stock');
        return $cost;
    }
    protected function decimal($value,int $scale): string { return number_format((float)$value,$scale,'.',''); }
    protected function line(int $variant,$qty,$cost): array
    {
        return ['variant_id'=>$variant,'quantity'=>$this->decimal($qty,3),'cost'=>$this->decimal($cost,2),'total'=>$this->decimal(abs((float)$qty)*(float)$cost,2)];
    }
}
