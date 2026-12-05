<?php
namespace App\Services\Public\Business\Admin\Inventory\Movements\StockTransfer;

use App\Models\Business;
use App\Models\Inventory\{StockTransfer,StockTransferItem};
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Inventory\Movements\{Inventory,InventoryDocumentService};
use Illuminate\Database\Eloquent\Model;

class StockTransferService extends InventoryDocumentService
{
    protected function action(): string { return Actions::TRANSFER; }
    protected function model(): string { return StockTransfer::class; }
    protected function rules(): array
    {
        return ['from_warehouse_id'=>'required|integer|min:1','to_warehouse_id'=>'required|integer|min:1|different:from_warehouse_id','variant_id'=>'required|integer|min:1','quantity'=>'required|numeric|decimal:0,3|min:0.001|max:999999','note'=>'nullable|string|max:255'];
    }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $from=$this->warehouse($business,(int)$data['from_warehouse_id']);$to=$this->warehouse($business,(int)$data['to_warehouse_id']);
        $variant=$this->variant($business,(int)$data['variant_id']);$qty=round((float)$data['quantity'],3);
        $record=StockTransfer::create($identity+['transfer_no'=>getGenerateCode(StockTransfer::where('business_id',$business->id),'transfer_no','TR'),'from_warehouse_id'=>$from->id,'to_warehouse_id'=>$to->id,'note'=>$data['note']??null]);
        StockTransferItem::create(['business_id'=>$business->id,'stock_transfer_id'=>$record->id,'variant_id'=>$variant->id,'quantity'=>$qty,'unit_cost'=>round((float)$variant->cost,2)]);
        return $record;
    }
    private function items(Business $business,Model $record)
    {
        return StockTransferItem::where('business_id',$business->id)->where('stock_transfer_id',$record->id)->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get();
    }
    public function snapshot(Business $business,int $id): array
    {
        $record=$this->document($business,$id);$items=$this->items($business,$record);
        return ['number'=>$record->transfer_no,'from_warehouse_id'=>(int)$record->from_warehouse_id,'to_warehouse_id'=>(int)$record->to_warehouse_id,'notes'=>$record->note,'total'=>$this->decimal($items->sum(fn($i)=>(float)$i->quantity*(float)$i->unit_cost),2),'items'=>$items->map(fn($i)=>['id'=>(int)$i->id]+$this->line((int)$i->variant_id,$i->quantity,$i->unit_cost))->all()];
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        $from=$this->warehouse($business,(int)$document->from_warehouse_id);$to=$this->warehouse($business,(int)$document->to_warehouse_id);
        if ($from->id===$to->id) $this->fail('Source and destination must differ.');
        $items=$this->items($business,$document);
        if ($items->count()!==1) $this->fail('Exactly one transfer item is required.');
        foreach ($items as $item) {
            $variant=$this->variant($business,(int)$item->variant_id);$qty=(float)$item->quantity;
            if ($qty<=0) $this->fail('Invalid transfer quantity.','quantity');
            $this->currentCost($variant,$item);$this->available($business,$variant,$from->id,$qty);
        }
    }
    protected function postDocument(Business $business,Model $document): void
    {
        foreach ($this->items($business,$document) as $item) {
            $variant=$this->variant($business,(int)$item->variant_id);$qty=(float)$item->quantity;$cost=(float)$item->unit_cost;
            $inventory=app(Inventory::class);
            $inventory->move($business,$variant,-$qty,'transfer_out',$cost,'transfer',$document->id,'Warehouse transfer',(int)$document->from_warehouse_id);
            $inventory->move($business,$variant,$qty,'transfer_in',$cost,'transfer',$document->id,'Warehouse transfer',(int)$document->to_warehouse_id);
            $item->update(['approval_status'=>'Approved','approved_by'=>$document->approved_by,'approved_at'=>$document->approved_at]);
        }
    }
}
