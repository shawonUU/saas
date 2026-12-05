<?php
namespace App\Services\Public\Business\Admin\Finance\PaymentRequests;
use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Models\Accounts\Payment;
use App\Models\Public\Business\Admin\Finance\PaymentRequests\FinancePaymentRequest;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Models\Public\Business\Admin\Purchase\PurchaseReturns\PurchaseReturn;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Finance\{FinanceDocumentService,Payments};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** The payment instruction is the source document; payments is the realized cash/ledger table. */
abstract class PaymentRequestService extends FinanceDocumentService
{
    abstract protected function kind(): string;
    protected function model(): string { return FinancePaymentRequest::class; }
    protected function rules(): array { return ['document_id'=>'required|integer|min:1','amount'=>'required|numeric|decimal:0,2|gt:0|max:99999999','method'=>'required|in:cash,bank','reference_no'=>'nullable|string|max:255']; }
    protected function submissionLocation(Business $business,BusinessUser $actor,array $data): array
    {
        return app(SalesLocation::class)->target($business,$actor,$this->kind()==='supplier'?'purchases':'orders',(int)$data['document_id']);
    }
    private function target(Business $business,int $id): Model
    {
        if ($this->kind()==='supplier') return Purchase::where('business_id',$business->id)->whereNull('deleted_at')->posted()->lockForUpdate()->findOrFail($id);
        return Order::where('business_id',$business->id)->whereNull('deleted_at')->whereIn('status',['confirmed','returned'])->where(fn($q)=>$q->whereNull('posting_status')->orWhere(fn($q)=>$q->where('posting_status','posted')->where('approval_status','Approved')))->lockForUpdate()->findOrFail($id);
    }
    private function number(Model $target): string { return (string)($this->kind()==='supplier'?$target->purchase_no:$target->order_no); }
    private function party(Model $target): int { return (int)($this->kind()==='supplier'?$target->supplier_id:$target->customer_id); }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $target=$this->target($business,(int)$data['document_id']);
        return FinancePaymentRequest::create($identity+['kind'=>$this->kind(),'document_id'=>$target->id,'document_no'=>$this->number($target),'party_id'=>$this->party($target),'amount'=>$this->positive($data['amount']),'method'=>$data['method'],'reference_no'=>$data['reference_no']??null,'payment_key'=>(string)Str::uuid()]);
    }
    protected function document(Business $business,int $id): Model
    {
        $doc=parent::document($business,$id);
        if ($doc->kind!==$this->kind()) $this->fail('Payment instruction kind mismatch.');
        return $doc;
    }
    public function snapshot(Business $business,int $id): array
    {
        $doc=$this->document($business,$id);$amount=$this->money($doc->amount);$cash=$doc->method==='cash'?'1000':'1100';
        $entries=$doc->kind==='supplier'?['2000'=>[$amount,0],$cash=>[0,$amount]]:[$cash=>[$amount,0],'1200'=>[0,$amount]];$lines=[];
        foreach($entries as $code=>[$d,$c]) $lines[]=['account'=>(string)$code,'debit'=>$this->money($d),'credit'=>$this->money($c)];
        return $this->review($business,$doc,$doc->code,(string)$doc->reference_no,$amount,['kind'=>$doc->kind,'document_id'=>(int)$doc->document_id,'document_no'=>$doc->document_no,'party_id'=>(int)$doc->party_id,'method'=>$doc->method,'reference'=>(string)$doc->reference_no,'payment_key'=>$doc->payment_key],$lines)+app(SalesLocation::class)->snapshot($doc);
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        $amount=$this->positive($document->amount);
        if ($document->posted_payment_id||!in_array($document->method,['cash','bank'],true)) $this->fail('Invalid or already posted payment instruction.');
        $target=$this->target($business,(int)$document->document_id);app(SalesLocation::class)->same($business,$document,$target);
        if ($this->number($target)!==$document->document_no||$this->party($target)!==(int)$document->party_id) $this->fail('Payment target changed. Cancel and resubmit.');
        $credit=$this->kind()==='supplier'?(float)PurchaseReturn::where('business_id',$business->id)->where('purchase_id',$target->id)->sum('ap_credit'):(float)$target->credited;
        $due=round((float)$target->total-(float)$target->paid-$credit,2);
        if ($amount>$due+.00001) $this->fail('Payment exceeds the current outstanding amount.','amount');
        if (Payment::where('business_id',$business->id)->where('request_key',$document->payment_key)->exists()) $this->fail('Payment identity already posted.');
    }
    protected function postDocument(Business $business,Model $document): void
    {
        $target=$this->target($business,(int)$document->document_id);$service=app(Payments::class);
        if ($this->kind()==='supplier') $service->payPurchase($business,$target,(float)$document->amount,$document->method,(string)$document->reference_no,$document->payment_key);
        else $service->payOrder($business,$target,(float)$document->amount,$document->method,(string)$document->reference_no,$document->payment_key);
        $payment=Payment::where('business_id',$business->id)->where('request_key',$document->payment_key)->firstOrFail();
        $document->update(['posted_payment_id'=>$payment->id]);
    }
}
