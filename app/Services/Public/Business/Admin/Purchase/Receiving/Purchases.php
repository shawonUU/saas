<?php
namespace App\Services\Public\Business\Admin\Purchase\Receiving;

use App\Models\Business;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Models\BusinessUser;
use App\Models\Configurations\Variant;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Models\Public\Business\Admin\Purchase\Receiving\PurchaseItem;
use App\Models\Public\Business\Admin\Purchase\PurchaseOrders\{PurchaseOrder,PurchaseOrderItem,PurchaseOrderReceipt};
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BusinessDateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Purchases
{
    public function __construct(private ApprovalEngine $approval) {}
    private function fail(string $message): never { throw ValidationException::withMessages(['purchase'=>$message]); }
    private function document(Business $business,int $id): Purchase { return Purchase::where('business_id',$business->id)->lockForUpdate()->findOrFail($id); }
    private function order(Business $business,int $id): PurchaseOrder
    {
        $po=PurchaseOrder::where('business_id',$business->id)->lockForUpdate()->findOrFail($id);
        if ($po->approval_status!=='Approved' || !in_array($po->status,['approved','partial'],true)) $this->fail('Purchase order must be approved and have remaining quantity.');
        return $po;
    }
    private function supplier(Business $business,?int $id): void
    {
        if ($id && !DB::table('config_suppliers')->where('business_id',$business->id)->where('id',$id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->exists()) $this->fail('Supplier must be active and approved.');
    }
    private function variant(Business $business,int $id): Variant
    {
        $variant=Variant::where('business_id',$business->id)->where('is_active',true)->lockForUpdate()->findOrFail($id);
        if (!$variant->product?->track_stock || !$variant->product->is_active || (int)$variant->product->business_id!==(int)$business->id) $this->fail('Goods receipts require active stock-tracked variants.');
        return $variant;
    }
    /** Persist real receipt and items; submit to the receiving workflow, never the PO workflow. */
    public function create(Business $business,array $data,BusinessUser $actor,?int $poId=null): Purchase
    {
        $this->approval->ready();
        $rules=['warehouse_id'=>'nullable|integer|min:1','request_key'=>'required|uuid','items'=>'required|array|min:1|max:100','pay_amount'=>'nullable|numeric|min:0','payment_method'=>'nullable|in:cash,bank'];
        $rules += $poId?['items.*.id'=>'required|integer|min:1','items.*.quantity'=>'required|numeric|min:0|max:999999']:['supplier_id'=>'nullable|integer|min:1','notes'=>'nullable|string|max:255','items.*.variant_id'=>'required|integer|min:1','items.*.quantity'=>'required|numeric|gt:0|max:999999','items.*.cost'=>'required|numeric|min:0|max:99999999'];
        $data=\Illuminate\Support\Facades\Validator::make($data,$rules)->validate();
        return DB::transaction(function()use($business,$data,$actor,$poId){
            $this->approval->lockBusiness($business);$this->approval->authorize($business,$actor,Actions::GRN,'create');
            $location=app(DocumentLocation::class);
            $po=$poId?PurchaseOrder::where('business_id',$business->id)->lockForUpdate()->findOrFail($poId):null;
            if($po){$location->assertCurrent($business,$actor,$po);if(isset($data['warehouse_id'])&&(int)$data['warehouse_id']!==(int)$po->warehouse_id)$this->fail('Receive into the warehouse specified on the PO.');}
            $warehouse=$location->choose($business,$actor,$po?(int)$po->warehouse_id:(isset($data['warehouse_id'])?(int)$data['warehouse_id']:null));
            $data['warehouse_id']=(int)$warehouse->id;
            $hash=hash('sha256',json_encode([$actor->id,$poId,$data],JSON_THROW_ON_ERROR));
            $existing=Purchase::where('business_id',$business->id)->where('request_key',$data['request_key'])->first();
            if ($existing) { $location->assertCurrent($business,$actor,$existing);if ($existing->request_hash!==$hash) $this->fail('Submission key already used.');return $existing; }
            $po=$poId?$this->order($business,$poId):null;$total=0;$items=[];$seen=[];
            foreach($data['items'] as $row){
                $qty=round((float)$row['quantity'],3);if ($qty<0) $this->fail('Invalid quantity.');if ($qty===0.0 && $po) continue;
                $source=null;
                if ($po){
                    $source=PurchaseOrderItem::where('business_id',$business->id)->where('purchase_order_id',$po->id)->lockForUpdate()->findOrFail($row['id']);
                    if (isset($seen[$source->id])) $this->fail('Duplicate PO line.');$seen[$source->id]=true;
                    if ($qty>round((float)$source->quantity-(float)$source->received_quantity,3)) $this->fail('Receipt exceeds remaining PO quantity.');
                }
                $variant=$this->variant($business,(int)($source?->variant_id??$row['variant_id']));
                $cost=round((float)($source?->cost??$row['cost']),2);if ($qty<=0 || $cost<0) $this->fail('Invalid quantity or cost.');
                $amount=round($qty*$cost,2);$total+=$amount;$items[]=['variant_id'=>$variant->id,'purchase_order_item_id'=>$source?->id,'quantity'=>$qty,'cost'=>$cost,'total'=>$amount];
            }
            $total=round($total,2);$pay=round((float)($data['pay_amount']??0),2);$method=$data['payment_method']??'cash';
            if (!$items || $total<=0 || $pay<0 || $pay>$total || !in_array($method,['cash','bank'],true)) $this->fail('Invalid receipt total, items or payment.');
            $supplier=$po?->supplier_id??($data['supplier_id']??null);$this->supplier($business,$supplier?(int)$supplier:null);
            $purchase=Purchase::create(['business_id'=>$business->id,'branch_id'=>$warehouse->branch_id,'warehouse_id'=>$warehouse->id,'supplier_id'=>$supplier,'purchase_order_id'=>$po?->id,'purchase_no'=>getGenerateCode(Purchase::where('business_id',$business->id),'purchase_no','GRN'),'total'=>$total,'notes'=>$po?'Received against '.$po->po_no:($data['notes']??null),'approval_status'=>'Pending','posting_status'=>'not_posted','requested_payment'=>$pay,'requested_payment_method'=>$method,'request_key'=>$data['request_key'],'request_hash'=>$hash]);
            foreach($items as $item) PurchaseItem::create(['business_id'=>$business->id,'purchase_id'=>$purchase->id]+$item);
            $this->approval->submit($business,$actor,Actions::GRN,$purchase->id);
            return $purchase->fresh();
        });
    }
    public function snapshot(Business $business,int $id): array
    {
        $p=$this->document($business,$id);
        return ['branch_id'=>(int)$p->branch_id,'warehouse_id'=>(int)$p->warehouse_id,'number'=>$p->purchase_no,'supplier_id'=>$p->supplier_id===null?null:(int)$p->supplier_id,'purchase_order_id'=>$p->purchase_order_id===null?null:(int)$p->purchase_order_id,'notes'=>$p->notes,'total'=>(string)$p->total,'requested_payment'=>(string)$p->requested_payment,'payment_method'=>$p->requested_payment_method,'items'=>$p->items()->where('business_id',$business->id)->orderBy('id')->get()->map(fn($i)=>['id'=>(int)$i->id,'variant_id'=>(int)$i->variant_id,'po_item_id'=>$i->purchase_order_item_id===null?null:(int)$i->purchase_order_item_id,'quantity'=>(string)$i->quantity,'cost'=>(string)$i->cost,'total'=>(string)$i->total])->all()];
    }
    public function validateSubmission(Business $business,int $id): void
    {
        $p=$this->document($business,$id);if ($p->posting_status!=='not_posted' || $p->approval_status!=='Pending') $this->fail('Receipt cannot be submitted.');
    }
    public function markSubmitted(Business $business,int $id): void { $this->validateSubmission($business,$id); }
    public function completeApproval(Business $business,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($business,Actions::GRN,$id,$actor,$decision);$purchase=$this->document($business,$id);$this->validateSubmission($business,$id);
        if ($decision!=='Approved') {$purchase->update(['approval_status'=>$decision]);return;}
        $this->supplier($business,$purchase->supplier_id?(int)$purchase->supplier_id:null);
        $po=$purchase->purchase_order_id?$this->order($business,(int)$purchase->purchase_order_id):null;
        app(DocumentLocation::class)->verify($business,(int)$purchase->branch_id,(int)$purchase->warehouse_id);
        if ($po && ((int)$purchase->supplier_id!==(int)$po->supplier_id||(int)$purchase->branch_id!==(int)$po->branch_id||(int)$purchase->warehouse_id!==(int)$po->warehouse_id)) $this->fail('PO supplier or receiving location changed.');
        $rows=$purchase->items()->where('business_id',$business->id)->orderBy('id')->lockForUpdate()->get();
        if ($rows->isEmpty() || (float)$purchase->total<=0 || round((float)$rows->sum('total'),2)!==round((float)$purchase->total,2) || (float)$purchase->paid!==0.0) $this->fail('Invalid or already processed receipt.');
        $seen=[];$sourceRows=[];
        foreach($rows as $item){
            if ($po){
                $source=PurchaseOrderItem::where('business_id',$business->id)->where('purchase_order_id',$po->id)->lockForUpdate()->findOrFail($item->purchase_order_item_id);
                if (isset($seen[$source->id]) || (int)$source->variant_id!==(int)$item->variant_id || (float)$source->cost!==(float)$item->cost || (float)$item->quantity>round((float)$source->quantity-(float)$source->received_quantity,3)) $this->fail('PO quantity or cost changed; cancel this receipt and submit a new one.');
                $seen[$source->id]=true;$sourceRows[]=[$source,(float)$item->quantity];
            }
            if ((float)$item->quantity<=0 || (float)$item->cost<0) $this->fail('Invalid receipt item.');
            $this->variant($business,(int)$item->variant_id);
        }
        // A pending document can survive a day close. Post on the current open business day, never backdate the ledger.
        $days=app(BusinessDateService::class);$state=$days->current($business);$state=$state->newQuery()->whereKey($state->id)->lockForUpdate()->firstOrFail();
        if ($days->status($state)['overdue']) $this->fail('Close the overdue business day before posting the receipt.');
        $date=$state->open_date->toDateString();
        if(DB::getDriverName()==='mysql') { $old=DB::selectOne('SELECT @saas_business_date AS value')->value;DB::statement('SET @saas_business_date=?',[$date]); }
        try {
            $purchase->update(['approval_status'=>'Approved','posting_status'=>'posting','approved_by'=>$actor,'approved_at'=>now()]);
            foreach($rows as $item){
                $variant=$this->variant($business,(int)$item->variant_id);$qty=(float)$item->quantity;$cost=(float)$item->cost;
                $oldQty=(float)$variant->stock;$oldCost=(float)$variant->cost;$avg=round(($oldQty*$oldCost+$qty*$cost)/max(.001,$oldQty+$qty),2);
                $variant->update(['cost'=>$avg]);app(Inventory::class)->move($business,$variant,$qty,'purchase',$cost,'purchase',$purchase->id,$purchase->purchase_no,(int)$purchase->warehouse_id);
            }
            $total=(float)$purchase->total;app(Accounting::class)->post($business,'purchase',$purchase->id,$purchase->purchase_no,['1300'=>[$total,0],'2000'=>[0,$total]]);
            // Set posted inside the same transaction before calling payment guard; all changes roll back on error.
            $purchase->update(['approval_status'=>'Approved','posting_status'=>'posted','posted_at'=>now(),'approved_by'=>$actor,'approved_at'=>now()]);
            if ((float)$purchase->requested_payment>0) app(Payments::class)->payPurchase($business,$purchase,(float)$purchase->requested_payment,$purchase->requested_payment_method);
            if ($po){
                PurchaseOrderReceipt::create(['business_id'=>$business->id,'purchase_order_id'=>$po->id,'purchase_id'=>$purchase->id]);
                foreach($sourceRows as [$source,$qty]) $source->increment('received_quantity',$qty);
                $remaining=$po->items()->where('business_id',$business->id)->whereColumn('received_quantity','<','quantity')->exists();$po->update(['status'=>$remaining?'partial':'received']);
            }
        } finally { if(DB::getDriverName()==='mysql') DB::statement('SET @saas_business_date=?',[$old]); }
    }
}
