<?php
namespace App\Services\Public\Business\Admin\Sales\Orders;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Models\Public\Business\Admin\Sales\Orders\{Order,SaleActionRequest};
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Sales\SalesDocumentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SaleCancellationApprovalService extends SalesDocumentService
{
    protected function action(): string {return Actions::SALE_CANCEL;}
    protected function permission(): string {return 'delete';}
    protected function model(): string {return SaleActionRequest::class;}
    protected function submissionLocation(Business $business,BusinessUser $actor,array $data): array
    {
        if($this->action()!==Actions::SALE_CANCEL)return [];
        return app(SalesLocation::class)->target($business,$actor,'orders',(int)$data['order_id']);
    }
    protected function rules(): array {return ['order_id'=>'required|integer|min:1','reason'=>'nullable|string|max:255'];}
    private function order(Business $business,int $id): Order {return Order::where('business_id',$business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);}
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $order=$this->order($business,(int)$data['order_id']);app(CancelSale::class)->validate($business,$order);
        if($this->action()===Actions::SALE_CANCEL)\App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireOnlineReview($business,$order,Actions::ONLINE_CANCEL);
        if(SaleActionRequest::where('business_id',$business->id)->where('kind','cancel')->where('document_id',$order->id)->where('approval_status','Pending')->exists())$this->fail('Cancellation already awaiting approval.');
        return SaleActionRequest::create($identity+['kind'=>'cancel','document_id'=>$order->id,'document_no'=>$order->order_no,'amount'=>$order->total,'reason'=>$data['reason']??null]);
    }
    public function snapshot(Business $business,int $id): array
    {
        $record=$this->document($business,$id);$order=$this->order($business,(int)$record->document_id);
        $lines=$order->items()->where('business_id',$business->id)->whereNull('deleted_at')->orderBy('id')->get()->map(fn($i)=>['variant_id'=>(int)$i->variant_id,'quantity'=>number_format((float)$i->quantity,3,'.',''),'cost'=>number_format((float)$i->cost,5,'.',''),'total'=>$this->money($i->line_total)])->all();
        return ['number'=>'Cancel '.$record->document_no,'total'=>$this->money($record->amount),'notes'=>$record->reason,'kind'=>$record->kind,'order_id'=>(int)$order->id,'status'=>$order->status,'delivery_status'=>$order->delivery_status,'paid'=>$this->money($order->paid),'credited'=>$this->money($order->credited),'items'=>$lines]+app(SalesLocation::class)->snapshot($record);
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        if($document->kind!=='cancel')$this->fail('Invalid cancellation instruction.');
        $order=$this->order($business,(int)$document->document_id);app(SalesLocation::class)->same($business,$document,$order);if($this->money($order->total)!==$this->money($document->amount)||$order->order_no!==$document->document_no)$this->fail('Order changed.');
        app(CancelSale::class)->validate($business,$order);
        if($this->action()===Actions::SALE_CANCEL)\App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireOnlineReview($business,$order,Actions::ONLINE_CANCEL);
    }
    protected function postDocument(Business $business,Model $document): void {app(CancelSale::class)->cancel($business,$this->order($business,(int)$document->document_id),(int)$document->id);}
}
