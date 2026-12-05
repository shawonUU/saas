<?php
namespace App\Services\Public\Business\Admin\Finance\Banking\BankTransfers;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Services\Public\Business\Admin\Finance\CentralFinanceLocation;
use App\Models\Accounts\CashTransfer;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Finance\FinanceDocumentService;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use Illuminate\Database\Eloquent\Model;

class BankTransferService extends FinanceDocumentService
{
    protected function submissionLocation(Business $business,BusinessUser $actor,array $data): array {return app(CentralFinanceLocation::class)->identity($business,$actor,$data);}
    protected function action(): string { return Actions::BANK_TRANSFER; }
    protected function model(): string { return CashTransfer::class; }
    protected function rules(): array { return ['finance_scope'=>'nullable|in:central,selected','direction'=>'required|in:cash_to_bank,bank_to_cash','amount'=>'required|numeric|decimal:0,2|gt:0|max:99999999','reference_no'=>'required|string|max:100']; }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        return CashTransfer::create($identity+['direction'=>$data['direction'],'amount'=>$this->positive($data['amount']),'reference_no'=>$data['reference_no']]);
    }
    private function entries(Model $doc): array
    {
        $amount=$this->positive($doc->amount);
        return $doc->direction==='cash_to_bank'?['1000'=>[0,$amount],'1100'=>[$amount,0]]:['1000'=>[$amount,0],'1100'=>[0,$amount]];
    }
    public function snapshot(Business $business,int $id): array
    {
        $doc=$this->document($business,$id);$lines=[];
        foreach($this->entries($doc) as $code=>[$debit,$credit]) $lines[]=['account'=>(string)$code,'debit'=>$this->money($debit),'credit'=>$this->money($credit)];
        return ['branch_id'=>$doc->branch_id===null?null:(int)$doc->branch_id]+$this->review($business,$doc,$doc->code,$doc->reference_no,$doc->amount,['direction'=>$doc->direction,'reference'=>$doc->reference_no,'allocation'=>$doc->branch_id===null?'central':'branch'],$lines);
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        app(CentralFinanceLocation::class)->validate($business,$document);
        $this->positive($document->amount);
        if (!in_array($document->direction,['cash_to_bank','bank_to_cash'],true)||trim((string)$document->reference_no)==='') $this->fail('Invalid transfer document.');
    }
    protected function postDocument(Business $business,Model $document): void
    {
        app(Accounting::class)->post($business,'cash_transfer',$document->id,'Cash/bank transfer: '.$document->reference_no,$this->entries($document));
    }
}
