<?php
namespace App\Services\Public\Business\Admin\Finance\Expenses\NewExpense;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,DocumentLocation};
use App\Models\Expanse\Expense;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Finance\FinanceDocumentService;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use Illuminate\Database\Eloquent\Model;

class ExpenseService extends FinanceDocumentService
{
    protected function locationIdentity(Business $business,BusinessUser $actor): array {return ['branch_id'=>app(DocumentLocation::class)->selectedBranch($business,$actor)];}
    protected function action(): string { return Actions::EXPENSE; }
    protected function model(): string { return Expense::class; }
    protected function rules(): array { return ['description'=>'required|string|max:255','amount'=>'required|numeric|decimal:0,2|gt:0|max:99999999','method'=>'required|in:cash,bank','expense_date'=>'required|date_format:Y-m-d']; }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        return Expense::create($identity+['description'=>$data['description'],'amount'=>$this->positive($data['amount']),'method'=>$data['method'],'expense_date'=>$data['expense_date']]);
    }
    public function snapshot(Business $business,int $id): array
    {
        $doc=$this->document($business,$id);$amount=$this->money($doc->amount);
        return ['branch_id'=>(int)$doc->branch_id]+$this->review($business,$doc,$doc->code,$doc->description,$amount,['method'=>$doc->method,'expense_date'=>(string)$doc->expense_date],[['account'=>$doc->method==='cash'?'1000':'1100','debit'=>'0.00','credit'=>$amount],['account'=>'6000','debit'=>$amount,'credit'=>'0.00']]);
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        $this->positive($document->amount);
        if(!app(BranchAccess::class)->active($business)->whereKey($document->branch_id)->exists())$this->fail('Expense branch is unavailable.');
        if (!in_array($document->method,['cash','bank'],true)||trim((string)$document->description)==='') $this->fail('Invalid expense document.');
    }
    protected function postDocument(Business $business,Model $document): void
    {
        $amount=$this->positive($document->amount);
        app(Accounting::class)->post($business,'expense',$document->id,$document->description,['6000'=>[$amount,0],$document->method==='cash'?'1000':'1100'=>[0,$amount]]);
    }
}
