<?php
namespace App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Services\Public\Business\Admin\Finance\CentralFinanceLocation;
use App\Models\Accounts\{Account,ManualJournal,Journal};
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Finance\FinanceDocumentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;
use App\Services\Public\Business\Admin\Finance\ChartOfAccounts\LedgerProfile;

class ManualJournalService extends FinanceDocumentService
{
    protected function submissionLocation(Business $business,BusinessUser $actor,array $data): array {return app(CentralFinanceLocation::class)->identity($business,$actor,$data);}
    protected function action(): string { return Actions::MANUAL_JOURNAL; }
    protected function model(): string { return ManualJournal::class; }
    protected function rules(): array
    {
        return ['finance_scope'=>'nullable|in:central,selected','voucher_type'=>'required|in:PV,RV,CV,JV','description'=>'required|string|max:255','lines'=>'required|array|min:2|max:30','lines.*.account_id'=>'required|integer|min:1','lines.*.debit'=>'required|numeric|decimal:0,2|min:0|max:99999999','lines.*.credit'=>'required|numeric|decimal:0,2|min:0|max:99999999'];
    }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $accountIds = array_unique(array_map('intval', array_column($data['lines'], 'account_id')));
        $accounts = LedgerProfile::selectable($business)->orderBy('accounts.id')
            ->lockForUpdate()->findOrFail(array_values($accountIds))->keyBy('id');

        $lines=[];
        foreach($data['lines'] as $line){
            $account = $accounts->get((int) $line['account_id']);
            $lines[]=['account_id'=>(int)$account->id,'account_code'=>(string)$account->code,'account_name'=>$account->name,'debit'=>$this->money($line['debit']),'credit'=>$this->money($line['credit'])];
        }
        $this->entries($business, $data['voucher_type'], $lines, $accounts);
        return ManualJournal::create($identity+['voucher_type'=>$data['voucher_type'],'reference_no'=>getGenerateCode(ManualJournal::where('business_id',$business->id),'reference_no',$data['voucher_type']),'description'=>$data['description'],'draft_lines'=>json_encode($lines,JSON_THROW_ON_ERROR)]);
    }
    private function lines(Model $doc): array
    {
        return json_decode((string)$doc->draft_lines,true,512,JSON_THROW_ON_ERROR);
    }
    private function entries(Business $business, string $type, array $lines, ?Collection $accounts = null): array
    {
        if (!in_array($type,['PV','RV','CV','JV'],true)||count($lines)<2||count($lines)>30) $this->fail('Invalid voucher or number of lines.','lines');
        // A saved voucher retains its reviewed accounts when the business changes category.
        $accounts ??= Account::where('business_id', $business->id)->whereNull('deleted_at')
            ->where('is_active', true)->whereIn('id', array_column($lines, 'account_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $entries=[];$totalDebit=0;$totalCredit=0;$cashDebit=0;$cashCredit=0;
        foreach($lines as $line){
            $account = $accounts->get((int) $line['account_id']);
            if (!$account||(string)$account->code!==$line['account_code']||$account->name!==$line['account_name']) $this->fail('Voucher account changed or became inactive. Cancel and resubmit.','lines');
            $code=(string)$account->code;
            if (isset($entries[$code])) $this->fail('Select each account only once.','lines');
            $d=(float)$line['debit'];$c=(float)$line['credit'];
            if (!is_finite($d)||!is_finite($c)||$d<0||$c<0||$d>99999999||$c>99999999||($d>0&&$c>0)) $this->fail('Invalid debit or credit.','lines');
            $dc=(int)round($d*100);$cc=(int)round($c*100);$totalDebit+=$dc;$totalCredit+=$cc;
            if (in_array($code,['1000','1010','1100','1110'],true)) {$cashDebit+=$dc;$cashCredit+=$cc;}
            elseif ($type==='CV') $this->fail('Contra vouchers require cash or bank accounts only.','lines');
            $entries[$code]=[$d,$c];
        }
        if ($totalDebit!==$totalCredit||$totalDebit===0) $this->fail('Unbalanced or empty voucher.','lines');
        $valid=match($type){'PV'=>$cashCredit>0&&$cashDebit===0,'RV'=>$cashDebit>0&&$cashCredit===0,'CV'=>$cashDebit>0&&$cashCredit>0,'JV'=>true};
        if (!$valid) $this->fail('Invalid cash or bank direction for this voucher.','lines');
        return $entries;
    }
    public function snapshot(Business $business,int $id): array
    {
        $doc=$this->document($business,$id);$lines=$this->lines($doc);$review=[];$total=0;
        foreach($lines as $line){$total+=(float)$line['debit'];$review[]=['account'=>$line['account_code'].' · '.$line['account_name'],'account_id'=>$line['account_id'],'debit'=>$line['debit'],'credit'=>$line['credit']];}
        return ['branch_id'=>$doc->branch_id===null?null:(int)$doc->branch_id]+$this->review($business,$doc,$doc->reference_no,$doc->description,$total,['voucher_type'=>$doc->voucher_type,'allocation'=>$doc->branch_id===null?'central':'branch'], $review);
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        app(CentralFinanceLocation::class)->validate($business,$document);
        if ($document->journal_id||trim((string)$document->description)==='') $this->fail('Voucher already posted or missing description.');
        $this->entries($business,$document->voucher_type,$this->lines($document));
    }
    protected function postDocument(Business $business,Model $document): void
    {
        $entries=$this->entries($business,$document->voucher_type,$this->lines($document));
        app(Accounting::class)->post($business,'manual',$document->id,$document->description,$entries);
        $document->update(['journal_id'=>Journal::where('business_id',$business->id)->where('source_type','manual')->where('source_id',$document->id)->firstOrFail()->id]);
    }
}
