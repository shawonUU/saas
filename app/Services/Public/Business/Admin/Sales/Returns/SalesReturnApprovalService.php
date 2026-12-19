<?php
namespace App\Services\Public\Business\Admin\Sales\Returns;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Sales\SalesDocumentService;
use Illuminate\Database\Eloquent\Model;

class SalesReturnApprovalService extends SalesDocumentService
{
    protected function action(): string { return Actions::SALE_RETURN; }
    protected function model(): string { return SaleReturn::class; }
    protected function submissionLocation(Business $business,BusinessUser $actor,array $data): array
    {
        if($this->action()!==Actions::SALE_RETURN)return [];
        $location=app(SalesLocation::class)->target($business,$actor,'orders',(int)$data['order_id']);
        $order=Order::where('business_id',$business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($data['order_id']);
        if($this->returnedParcel($order))$this->approval->authorize($business,$actor,Actions::ONLINE_RETURN,'update');
        return $location;
    }
    private function returnedParcel(Order $order):bool {return $order->channel==='online'&&$order->delivery_status==='returned';}
    protected function rules(): array {return ['order_id'=>'required|integer|min:1','reason'=>'nullable|string|max:255','received'=>'nullable|boolean','items'=>'required|array|min:1|max:100','items.*.order_item_id'=>'required|integer|distinct','items.*.quantity'=>'required|numeric|decimal:0,3|min:0|max:999999','items.*.restock'=>'nullable|boolean'];}
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $service=app(Returns::class);$prepared=$service->prepare($business,$data,null,$this->action()===Actions::ONLINE_RETURN?(int)$data['customer_request_id']:null);
        if($this->action()===Actions::SALE_RETURN&&!$this->returnedParcel($prepared['order']))\App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireOnlineReview($business,$prepared['order'],Actions::ONLINE_RETURN);
        $return=SaleReturn::create($identity+['order_id'=>$prepared['order']->id,'amount'=>$prepared['amount'],'reason'=>$data['reason']??null,'approval_input'=>json_encode($prepared['snapshot'],JSON_THROW_ON_ERROR)]);
        $service->saveItems($business,$return,$prepared);return $return;
    }
    private function items(Business $business,Model $document)
    {return $document->items()->where('business_id',$business->id)->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get();}
    public function snapshot(Business $business,int $id): array
    {
        $record=$this->document($business,$id);$input=json_decode($record->approval_input,true,512,JSON_THROW_ON_ERROR);
        $saved=$this->items($business,$record);$items=[];
        foreach($saved as $i=>$line){$original=$input['items'][$i]??[];$items[]=['id'=>(int)$line->id,'order_item_id'=>(int)$line->order_item_id,'variant_id'=>$original['variant_id']??0,'quantity'=>number_format((float)$line->quantity,3,'.',''),'cost'=>$original['cost']??'0.00','total'=>$this->money($line->amount)]+(array_key_exists('restock',$original)?['restock'=>(bool)$line->restock]:[]);}
        $order=Order::where('business_id',$business->id)->whereNull('deleted_at')->findOrFail($record->order_id);
        return ['number'=>'Return #'.$record->id,'order_id'=>(int)$record->order_id,'notes'=>$record->reason,'total'=>$this->money($record->amount),'items'=>$items,'calculation'=>$input]+app(SalesLocation::class)->snapshot($record)
            +($this->returnedParcel($order)?['order_channel'=>'online','delivery_status'=>'returned']:[]);
    }
    private function prepareSaved(Business $business,Model $document): array
    {
        if((float)$document->refunded!==0.0)$this->fail('Unposted return cannot have refunds.');
        $input=json_decode($document->approval_input,true,512,JSON_THROW_ON_ERROR);
        $items=$this->items($business,$document);$data=['order_id'=>$document->order_id,'reason'=>$document->reason,'received'=>$input['received']??true,'items'=>$items->map(fn($i)=>['order_item_id'=>$i->order_item_id,'quantity'=>$i->quantity,'restock'=>(bool)$i->restock])->all()];
        $prepared=app(Returns::class)->prepare($business,$data,(int)$document->id);
        app(SalesLocation::class)->same($business,$document,$prepared['order']);
        if($this->action()===Actions::SALE_RETURN&&!$this->returnedParcel($prepared['order']))\App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireOnlineReview($business,$prepared['order'],Actions::ONLINE_RETURN);
        // Older approved-input snapshots used implicit receipt/restocking. Preserve those
        // snapshots; every newly submitted delivery return records an explicit receipt.
        if(!array_key_exists('received',$input))$input['received']=$prepared['snapshot']['received'];
        foreach($input['items'] as &$line)$line['restock']=(bool)($line['restock']??true);
        unset($line);
        if($prepared['snapshot']!==$input || $this->money($document->amount)!==$input['amount'] || count($input['items'])!==$items->count())$this->fail('Return quantity, credit or tax allocation changed. Cancel and resubmit.');
        foreach($items as $i=>$line)if($this->money($line->amount)!==$input['items'][$i]['total'])$this->fail('Saved return item amount changed.');
        return $prepared;
    }
    protected function validateDocument(Business $business,Model $document): void {$this->prepareSaved($business,$document);}
    protected function postDocument(Business $business,Model $document): void {app(Returns::class)->postDocument($business,$document,$this->prepareSaved($business,$document));}
}
