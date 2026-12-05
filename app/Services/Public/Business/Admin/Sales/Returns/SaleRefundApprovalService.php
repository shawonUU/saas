<?php
namespace App\Services\Public\Business\Admin\Sales\Returns;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Models\Public\Business\Admin\Sales\Orders\SaleActionRequest;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Services\Public\Business\Admin\Sales\SalesDocumentService;
use Illuminate\Database\Eloquent\Model;

class SaleRefundApprovalService extends SalesDocumentService
{
    protected function action(): string {return Actions::SALE_REFUND;}
    protected function permission(): string {return 'update';}
    protected function model(): string {return SaleActionRequest::class;}
    protected function submissionLocation(Business $business,BusinessUser $actor,array $data): array
    {
        if($this->action()!==Actions::SALE_REFUND)return [];
        return app(SalesLocation::class)->target($business,$actor,'returns',(int)$data['return_id']);
    }
    protected function rules(): array {return ['return_id'=>'required|integer|min:1','amount'=>'required|numeric|decimal:0,2|min:0.01|max:99999999','method'=>'required|in:cash,bank','reference_no'=>'nullable|string|max:255'];}
    private function saleReturn(Business $business,int $id): SaleReturn {return SaleReturn::where('business_id',$business->id)->whereNull('deleted_at')->posted()->lockForUpdate()->findOrFail($id);}
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $return=$this->saleReturn($business,(int)$data['return_id']);$amount=$this->positive($data['amount']);app(Payments::class)->validateRefund($business,$return,$amount,$data['method']);
        if(SaleActionRequest::where('business_id',$business->id)->where('kind','refund')->where('document_id',$return->id)->where('approval_status','Pending')->exists())$this->fail('A refund is already awaiting approval.');
        return SaleActionRequest::create($identity+['kind'=>'refund','document_id'=>$return->id,'document_no'=>'Return #'.$return->id,'amount'=>$amount,'method'=>$data['method'],'reference_no'=>$data['reference_no']??null]);
    }
    public function snapshot(Business $business,int $id): array
    {
        $record=$this->document($business,$id);$return=$this->saleReturn($business,(int)$record->document_id);
        return $this->review($business,$record,'Refund '.$record->document_no,'Refund after final approval',$record->amount,['method'=>$record->method,'reference'=>$record->reference_no,'kind'=>$record->kind,'document_id'=>(int)$record->document_id,'document_no'=>$record->document_no], [['account'=>'1200','debit'=>$this->money($record->amount),'credit'=>'0.00'],['account'=>$record->method==='bank'?'1100':'1000','debit'=>'0.00','credit'=>$this->money($record->amount)]])+['return_amount'=>$this->money($return->amount),'already_refunded'=>$this->money($return->refunded),'order_id'=>(int)$return->order_id]+app(SalesLocation::class)->snapshot($record);
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        if($document->kind!=='refund')$this->fail('Invalid refund instruction.');
        $return=$this->saleReturn($business,(int)$document->document_id);app(SalesLocation::class)->same($business,$document,$return);
        app(Payments::class)->validateRefund($business,$return,(float)$document->amount,(string)$document->method);
    }
    protected function postDocument(Business $business,Model $document): void {app(Payments::class)->refund($business,$this->saleReturn($business,(int)$document->document_id),(float)$document->amount,(string)$document->method,(string)$document->reference_no,(int)$document->id);}
}
