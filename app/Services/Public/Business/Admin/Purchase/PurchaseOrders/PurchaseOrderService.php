<?php
namespace App\Services\Public\Business\Admin\Purchase\PurchaseOrders;

use App\Models\Business;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Models\BusinessUser;
use App\Models\Configurations\Variant;
use App\Models\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrder;
use App\Models\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderItem;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService
{
    public function __construct(private ApprovalEngine $approval) {}
    public function createDraft(Business $business,BusinessUser $actor,array $data): PurchaseOrder
    {
        $this->approval->ready();
        $data=\Illuminate\Support\Facades\Validator::make($data,['warehouse_id'=>'nullable|integer|min:1','request_key'=>'required|uuid','intent'=>'nullable|in:draft,submit','supplier_id'=>'required|integer|min:1','notes'=>'nullable|string|max:1000','items'=>'required|array|min:1|max:100','items.*.variant_id'=>'required|integer|min:1','items.*.quantity'=>'required|numeric|gt:0|max:999999','items.*.cost'=>'required|numeric|min:0|max:99999999'])->validate();
        return DB::transaction(function()use($business,$actor,$data){
            $this->approval->lockBusiness($business);$this->approval->authorize($business,$actor,Actions::PO,'create');
            $location=app(DocumentLocation::class);$warehouse=$location->choose($business,$actor,isset($data['warehouse_id'])?(int)$data['warehouse_id']:null);
            $data['warehouse_id']=(int)$warehouse->id;
            $hash=hash('sha256',json_encode([$actor->id,$data],JSON_THROW_ON_ERROR));
            $existing=PurchaseOrder::where('business_id',$business->id)->where('request_key',$data['request_key'])->first();
            if ($existing) { $location->assertCurrent($business,$actor,$existing);if ($existing->request_hash!==$hash) throw ValidationException::withMessages(['request_key'=>'Submission key already used.']);return $existing; }
            $this->supplier($business,(int)$data['supplier_id']);$lines=[];$total=0;
            foreach($data['items'] as $row){
                $variant=Variant::where('business_id',$business->id)->where('is_active',true)->findOrFail($row['variant_id']);
                if (!$variant->product || (int)$variant->product->business_id!==(int)$business->id || !$variant->product->is_active) throw ValidationException::withMessages(['items'=>'Inactive product.']);
                $qty=round((float)$row['quantity'],3);$cost=round((float)$row['cost'],2);if ($qty<=0 || $cost<0) throw ValidationException::withMessages(['items'=>'Invalid quantity or cost.']);
                $line=round($qty*$cost,2);$total+=$line;$lines[]=[$variant->id,$qty,$cost,$line];
            }
            $po=PurchaseOrder::create(['business_id'=>$business->id,'branch_id'=>$warehouse->branch_id,'warehouse_id'=>$warehouse->id,'po_no'=>getGenerateCode(PurchaseOrder::where('business_id',$business->id),'po_no','PO'),'supplier_id'=>$data['supplier_id'],'notes'=>$data['notes']??null,'status'=>'draft','approval_status'=>'Pending','total'=>round($total,2),'request_key'=>$data['request_key'],'request_hash'=>$hash]);
            foreach($lines as [$variant,$qty,$cost,$line]) PurchaseOrderItem::create(['business_id'=>$business->id,'purchase_order_id'=>$po->id,'variant_id'=>$variant,'quantity'=>$qty,'cost'=>$cost,'total'=>$line]);
            if (($data['intent']??'draft')==='submit') $this->approval->submit($business,$actor,Actions::PO,$po->id,'create');
            return $po->fresh();
        });
    }
    private function supplier(Business $business,int $id): void
    {
        if (!DB::table('config_suppliers')->where('business_id',$business->id)->where('id',$id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->exists()) throw ValidationException::withMessages(['supplier_id'=>'Supplier must be active and approved.']);
    }
    private function document(Business $business,int $id): PurchaseOrder { return PurchaseOrder::where('business_id',$business->id)->lockForUpdate()->findOrFail($id); }
    public function snapshot(Business $business,int $id): array
    {
        $po=$this->document($business,$id);
        return ['branch_id'=>(int)$po->branch_id,'warehouse_id'=>(int)$po->warehouse_id,'number'=>$po->po_no,'supplier_id'=>(int)$po->supplier_id,'notes'=>$po->notes,'total'=>(string)$po->total,'items'=>$po->items()->where('business_id',$business->id)->orderBy('id')->get()->map(fn($i)=>['id'=>(int)$i->id,'variant_id'=>(int)$i->variant_id,'quantity'=>(string)$i->quantity,'cost'=>(string)$i->cost,'total'=>(string)$i->total])->all()];
    }
    public function validateSubmission(Business $business,int $id): void
    {
        $po=$this->document($business,$id);if ($po->status!=='draft') throw ValidationException::withMessages(['approval'=>'Only draft purchase orders can be submitted.']);
        app(DocumentLocation::class)->verify($business,(int)$po->branch_id,(int)$po->warehouse_id);$this->supplier($business,(int)$po->supplier_id);
        $this->validateItems($business,$po);
    }
    private function validateItems(Business $business,PurchaseOrder $po): void
    {
        $items=$po->items()->where('business_id',$business->id)->get();
        if ($items->isEmpty() || round((float)$items->sum('total'),2)!==round((float)$po->total,2)) throw ValidationException::withMessages(['items'=>'Invalid purchase order items or total.']);
        foreach($items as $item){
            $variant=Variant::where('business_id',$business->id)->where('is_active',true)->findOrFail($item->variant_id);
            if (!$variant->product || (int)$variant->product->business_id!==(int)$business->id || !$variant->product->is_active || (float)$item->quantity<=0 || (float)$item->cost<0) throw ValidationException::withMessages(['items'=>'Invalid or inactive purchase order item.']);
        }
    }
    public function markSubmitted(Business $business,int $id): void { $this->document($business,$id)->update(['status'=>'submitted','approval_status'=>'Pending']); }
    public function completeApproval(Business $business,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($business,Actions::PO,$id,$actor,$decision);$po=$this->document($business,$id);
        if (!in_array($po->status,['draft','submitted'],true) || $po->approval_status!=='Pending') throw ValidationException::withMessages(['approval'=>'Purchase order is not awaiting approval.']);
        if ($decision==='Approved') { app(DocumentLocation::class)->verify($business,(int)$po->branch_id,(int)$po->warehouse_id);$this->supplier($business,(int)$po->supplier_id);$this->validateItems($business,$po); }
        $po->update(['status'=>strtolower($decision),'approval_status'=>$decision,'approved_by'=>$decision==='Approved'?$actor:null,'approved_at'=>$decision==='Approved'?now():null]);
    }
}
