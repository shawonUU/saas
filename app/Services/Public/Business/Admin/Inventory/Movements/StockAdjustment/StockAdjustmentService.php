<?php
namespace App\Services\Public\Business\Admin\Inventory\Movements\StockAdjustment;

use App\Models\Business;
use App\Models\Configurations\Warehouse;
use App\Models\Public\Business\Admin\Inventory\Movements\StockAdjustment\StockAdjustment;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Inventory\Movements\{Inventory,InventoryDocumentService};
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use Illuminate\Database\Eloquent\Model;

class StockAdjustmentService extends InventoryDocumentService
{
    protected function action(): string { return Actions::ADJUSTMENT; }
    protected function model(): string { return StockAdjustment::class; }
    protected function rules(): array
    {
        return ['warehouse_id'=>'nullable|integer|min:1','variant_id'=>'required|integer|min:1','quantity'=>'required|numeric|decimal:0,3|not_in:0|between:-99999999,99999999','note'=>'required|string|max:255'];
    }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $branches=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class);
        if(empty($data['warehouse_id'])&&$branches->ready()&&$branches->multiple($business))$this->fail('Select a warehouse for this branch.','warehouse_id');
        $warehouse=!empty($data['warehouse_id'])?$this->warehouse($business,(int)$data['warehouse_id']):Warehouse::where('business_id',$business->id)->where('code','MAIN')->whereNull('deleted_at')->where('is_active',true)->first();
        if (!$warehouse) $this->fail('An active MAIN warehouse is required before submitting an adjustment.','warehouse_id');
        $variant=$this->variant($business,(int)$data['variant_id']);
        return StockAdjustment::create($identity+['warehouse_id'=>$warehouse->id,'variant_id'=>$variant->id,'quantity'=>round((float)$data['quantity'],3),'unit_cost'=>round((float)$variant->cost,2),'note'=>$data['note']]);
    }
    public function snapshot(Business $business,int $id): array
    {
        $document=$this->document($business,$id);$line=$this->line((int)$document->variant_id,$document->quantity,$document->unit_cost);
        return ['number'=>$document->code,'warehouse_id'=>(int)$document->warehouse_id,'notes'=>$document->note,'total'=>$line['total'],'items'=>[$line]];
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        $this->warehouse($business,(int)$document->warehouse_id);$variant=$this->variant($business,(int)$document->variant_id);$qty=(float)$document->quantity;
        if ($qty==0 || trim((string)$document->note)==='') $this->fail('Adjustment needs a nonzero quantity and a reason.','quantity');
        $this->currentCost($variant,$document);$this->available($business,$variant,(int)$document->warehouse_id,-$qty);
    }
    protected function postDocument(Business $business,Model $document): void
    {
        $variant=$this->variant($business,(int)$document->variant_id);$qty=(float)$document->quantity;$cost=(float)$document->unit_cost;
        // New source key avoids collisions with old adjustment journals whose source ID was a movement ID.
        app(Inventory::class)->move($business,$variant,$qty,'adjustment',$cost,'stock_adjustment',$document->id,$document->note,(int)$document->warehouse_id);
        $amount=round(abs($qty)*$cost,2);
        if ($amount>0) app(Accounting::class)->post($business,'stock_adjustment',$document->id,'Stock adjustment: '.mb_substr($document->note,0,220),$qty>0?['1300'=>[$amount,0],'3000'=>[0,$amount]]:['6000'=>[$amount,0],'1300'=>[0,$amount]]);
    }
}
