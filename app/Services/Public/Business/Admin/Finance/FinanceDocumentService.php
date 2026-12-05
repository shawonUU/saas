<?php
namespace App\Services\Public\Business\Admin\Finance;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use Illuminate\Database\Eloquent\Model;
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BusinessDateService;
use Illuminate\Support\Facades\{DB,Schema,Validator};
use Illuminate\Validation\ValidationException;

/** Create the source document first. The central engine alone authorizes financial posting. */
abstract class FinanceDocumentService
{
    public function __construct(protected ApprovalEngine $approval) {}
    abstract protected function action(): string;
    abstract protected function model(): string;
    abstract protected function rules(): array;
    abstract protected function createDocument(Business $business,array $data,array $identity): Model;
    abstract public function snapshot(Business $business,int $id): array;
    abstract protected function validateDocument(Business $business,Model $document): void;
    abstract protected function postDocument(Business $business,Model $document): void;
    protected function permission(): string { return 'create'; }
    /** Server-derived identity; never accept tenant/location identity from an untrusted form. */
    protected function locationIdentity(Business $business,BusinessUser $actor): array {return [];}
    protected function submissionLocation(Business $business,BusinessUser $actor,array $data): array {return $this->locationIdentity($business,$actor);}
    protected function ready(): void
    {
        $this->approval->ready();
        if (!Schema::hasColumn('expenses','posting_status') || !Schema::hasColumn('manual_journals','draft_lines') || !Schema::hasColumn('cash_transfers','posting_status') || !Schema::hasTable('finance_payment_requests')) $this->fail('Run the Phase 3 finance document approval migration first.');
    }
    protected function fail(string $message,string $field='approval'): never { throw ValidationException::withMessages([$field=>$message]); }
    public function submit(Business $business,BusinessUser $actor,array $data): Model
    {
        $this->ready();
        $data=Validator::make($data,['request_key'=>'required|uuid']+$this->rules())->validate();
        return DB::transaction(function()use($business,$actor,$data){
            $this->approval->lockBusiness($business);$this->approval->authorize($business,$actor,$this->action(),$this->permission());
            $location=$this->submissionLocation($business,$actor,$data);
            $identity=[$this->action(),(int)$actor->id,$data];if($location)$identity[]=$location;
            $hash=hash('sha256',json_encode($identity,JSON_THROW_ON_ERROR));$model=$this->model();
            $existing=$model::where('business_id',$business->id)->where('request_key',$data['request_key'])->lockForUpdate()->first();
            if ($existing) {
                if ($existing->deleted_at || $existing->request_hash!==$hash || (array_key_exists('branch_id',$location)&&($existing->branch_id===null?null:(int)$existing->branch_id)!==$location['branch_id'])||(array_key_exists('warehouse_id',$location)&&($existing->warehouse_id===null?null:(int)$existing->warehouse_id)!==$location['warehouse_id'])) $this->fail('Request key already used with different data.','request_key');
                return $existing;
            }
            $document=$this->createDocument($business,$data,['business_id'=>$business->id,'request_key'=>$data['request_key'],'request_hash'=>$hash,'approval_status'=>'Pending','posting_status'=>'not_posted']+$location);
            $this->approval->submit($business,$actor,$this->action(),(int)$document->id,$this->permission());
            return $document->fresh();
        });
    }
    protected function document(Business $business,int $id): Model
    {
        $this->ready();$model=$this->model();
        return $model::where('business_id',$business->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
    }
    public function validateSubmission(Business $business,int $id): void
    {
        $document=$this->document($business,$id);
        if ($document->approval_status!=='Pending' || $document->posting_status!=='not_posted') $this->fail('Document is not awaiting approval.');
        $this->validateDocument($business,$document);
    }
    public function markSubmitted(Business $business,int $id): void { $this->document($business,$id); }
    public function completeApproval(Business $business,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($business,$this->action(),$id,$actor,$decision);
        $document=$this->document($business,$id);
        if ($document->approval_status!=='Pending' || $document->posting_status!=='not_posted') $this->fail('Document is already processed.');
        if ($decision!=='Approved') { $document->update(['approval_status'=>$decision]);return; }
        $this->validateDocument($business,$document);
        $days=app(BusinessDateService::class);$state=$days->current($business);$state=$state->newQuery()->whereKey($state->id)->lockForUpdate()->firstOrFail();
        if ($days->status($state)['overdue']) $this->fail('Close the overdue business day before posting.','business_date');
        $date=$state->open_date->toDateString();$mysql=DB::getDriverName()==='mysql';
        if ($mysql) { $old=DB::selectOne('SELECT @saas_business_date AS value')->value; DB::statement('SET @saas_business_date=?',[$date]); }
        try {
            $document->update(['approval_status'=>'Approved','approved_by'=>$actor,'approved_at'=>now(),'posting_status'=>'posting']);
            $this->postDocument($business,$document);
            $document->update(['posting_status'=>'posted','posted_at'=>now(),'posting_business_date'=>$date]);
        } finally { if ($mysql) DB::statement('SET @saas_business_date=?',[$old]); }
    }
    protected function money($value): string { return number_format((float)$value,2,'.',''); }
    protected function positive($value): float
    {
        $amount=round((float)$value,2);
        if (!is_finite($amount)||$amount<=0||$amount>99999999) $this->fail('Enter a positive amount within the allowed range.','amount');
        return $amount;
    }
    protected function review(Business $business,Model $doc,string $number,string $notes,$total,array $details,array $lines=[]): array
    {
        return ['number'=>$number,'notes'=>$notes,'total'=>$this->money($total),'finance_details'=>$details,'journal_lines'=>$lines,'items'=>[]];
    }
}
