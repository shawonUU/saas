<?php
namespace App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Models\Ecommerce\CancellationRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalActionRegistry as Actions,ApprovalEngine};
use App\Services\Public\Business\Admin\Sales\Orders\SaleCancellationApprovalService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;

class OnlineCancellationApprovalService extends SaleCancellationApprovalService
{
    protected function action(): string {return Actions::ONLINE_CANCEL;}
    protected function permission(): string {return 'update';}
    protected function ready(): void {parent::ready();if(!Schema::hasColumn('ecommerce_cancellation_requests','sale_action_request_id'))$this->fail('Run Phase 4C migration.');}
    protected function rules(): array {return ['customer_request_id'=>'required|integer|min:1','admin_note'=>'nullable|string|max:255'];}
    protected function submissionLocation(Business $b,BusinessUser $actor,array $data): array
    {
        $r=$this->requestRow($b,(int)$data['customer_request_id']);
        return app(SalesLocation::class)->target($b,$actor,'orders',(int)$r->order_id);
    }
    private function requestRow(Business $b,int $id): CancellationRequest {return CancellationRequest::where('business_id',$b->id)->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);}
    private function linked(Business $b,int $id): CancellationRequest {return CancellationRequest::where('business_id',$b->id)->whereNull('deleted_at')->where('sale_action_request_id',$id)->lockForUpdate()->firstOrFail();}
    private function checkRequest(Business $b,CancellationRequest $r): void
    {
        $o=Order::where('business_id',$b->id)->whereNull('deleted_at')->where('channel','online')->where('customer_id',$r->customer_id)->lockForUpdate()->findOrFail($r->order_id);
        if($r->status!=='pending'||!app(CancellationRequestService::class)->eligible($o))$this->fail('Online cancellation is no longer eligible.');
    }
    public function reviewCustomerRequest(Business $b,BusinessUser $actor,int $id,array $data): CancellationRequest
    {
        $this->ready();return DB::transaction(function()use($b,$actor,$id,$data){
            $this->approval->lockBusiness($b);$this->approval->authorize($b,$actor,$this->action(),'update');$r=$this->requestRow($b,$id);app(SalesLocation::class)->target($b,$actor,'orders',(int)$r->order_id);
            if($r->sale_action_request_id||$r->status!=='pending')$this->fail('Request already submitted or reviewed.');
            if(($data['decision']??null)==='rejected'){if(trim((string)($data['admin_note']??''))===''||mb_strlen((string)$data['admin_note'])>255)$this->fail('Rejection note is required.','admin_note');$r->update(['status'=>'rejected','approval_status'=>'Rejected','admin_note'=>$data['admin_note']??null,'reviewed_by'=>$actor->id,'reviewed_at'=>now()]);return $r->fresh();}
            if(($data['decision']??null)!=='approved')$this->fail('Invalid decision.');
            $this->approval->authorize($b,$actor,Actions::SALE_CANCEL,'delete');
            $this->submit($b,$actor,['request_key'=>(string)Str::uuid(),'customer_request_id'=>$id,'admin_note'=>$data['admin_note']??null]);return $r->fresh();
        });
    }
    public function submit(Business $b,BusinessUser $actor,array $data): Model
    {$this->approval->authorize($b,$actor,Actions::SALE_CANCEL,'delete');return parent::submit($b,$actor,$data);}
    protected function createDocument(Business $b,array $data,array $identity): Model
    {
        $r=$this->requestRow($b,(int)$data['customer_request_id']);$this->checkRequest($b,$r);
        if($r->sale_action_request_id)$this->fail('Cancellation already submitted.');
        $doc=parent::createDocument($b,['order_id'=>$r->order_id,'reason'=>$r->reason],$identity);
        $r->update(['sale_action_request_id'=>$doc->id,'approval_status'=>'Pending','admin_note'=>$data['admin_note']??null]);return $doc;
    }
    public function snapshot(Business $b,int $id): array
    {$r=$this->linked($b,$id);return parent::snapshot($b,$id)+['customer_request_id'=>(int)$r->id,'customer_id'=>(int)$r->customer_id,'request_order_id'=>(int)$r->order_id,'request_reason'=>$r->reason,'review_note'=>$r->admin_note];}
    protected function validateDocument(Business $b,Model $doc): void
    {$r=$this->linked($b,$doc->id);$this->checkRequest($b,$r);if((int)$doc->document_id!==(int)$r->order_id)$this->fail('Cancellation request mismatch.');parent::validateDocument($b,$doc);}
    public function completeApproval(Business $b,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        $engine->assertGrant($b,$this->action(),$id,$actor,$decision);$r=$this->linked($b,$id);parent::completeApproval($b,$id,$actor,$decision,$engine);
        $r->update(['status'=>$decision==='Approved'?'approved':'rejected','approval_status'=>$decision,'reviewed_by'=>$actor,'reviewed_at'=>now(),'approved_by'=>$decision==='Approved'?$actor:null,'approved_at'=>$decision==='Approved'?now():null]);
    }
}
