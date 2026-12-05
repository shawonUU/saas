<?php
namespace App\Services\Public\Business\Admin\Inventory\Movements\Wastage;

use App\Models\{Business,BusinessUser};
use App\Models\Public\Business\Admin\Inventory\Movements\Wastage\Wastage;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Inventory\Movements\{Inventory,InventoryDocumentService};
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use Illuminate\Database\Eloquent\Model;

class WastageService extends InventoryDocumentService
{
    protected function action(): string { return Actions::WASTAGE; }
    protected function model(): string { return Wastage::class; }
    protected function rules(): array
    {
        return ['variant_id'=>'required|integer|min:1','warehouse_id'=>'required|integer|min:1','quantity'=>'required|numeric|decimal:0,3|min:0.001|max:999999','reason'=>'required|string|max:2000'];
    }
    // Explicit authenticated tenant user is required, even for non-HTTP callers.
    public function post(Business $business,array $data,BusinessUser $actor): Wastage { return $this->submit($business,$actor,$data); }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $warehouse=$this->warehouse($business,(int)$data['warehouse_id']);$variant=$this->variant($business,(int)$data['variant_id']);
        return Wastage::create($identity+['warehouse_id'=>$warehouse->id,'variant_id'=>$variant->id,'quantity'=>round((float)$data['quantity'],3),'unit_cost'=>round((float)$variant->cost,2),'reason'=>trim($data['reason']),'posted_at'=>null]);
    }
    public function snapshot(Business $business,int $id): array
    {
        $document=$this->document($business,$id);$line=$this->line((int)$document->variant_id,$document->quantity,$document->unit_cost);
        return ['number'=>$document->code,'warehouse_id'=>(int)$document->warehouse_id,'notes'=>$document->reason,'total'=>$line['total'],'items'=>[$line]];
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        $this->warehouse($business,(int)$document->warehouse_id);$variant=$this->variant($business,(int)$document->variant_id);$qty=(float)$document->quantity;
        if ($qty<=0 || trim((string)$document->reason)==='') $this->fail('Enter a positive wastage quantity and its reason.','quantity');
        $this->currentCost($variant,$document);$this->available($business,$variant,(int)$document->warehouse_id,$qty);
    }
    protected function postDocument(Business $business,Model $document): void
    {
        $variant=$this->variant($business,(int)$document->variant_id);$qty=(float)$document->quantity;$cost=(float)$document->unit_cost;
        app(Inventory::class)->move($business,$variant,-$qty,'wastage',$cost,'restaurant_wastage',$document->id,mb_substr($document->reason,0,250),(int)$document->warehouse_id);
        $amount=round($qty*$cost,2);
        if ($amount>0) app(Accounting::class)->post($business,'restaurant_wastage',$document->id,t('Stock wastage','মজুত অপচয়').' '.$document->code,['5120'=>[$amount,0],'1300'=>[0,$amount]]);
    }
}
