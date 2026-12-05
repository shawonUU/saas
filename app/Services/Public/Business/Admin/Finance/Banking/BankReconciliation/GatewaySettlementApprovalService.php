<?php
namespace App\Services\Public\Business\Admin\Finance\Banking\BankReconciliation;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Accounts\GatewayPayment;
use App\Models\Public\Business\Admin\Finance\Banking\BankReconciliation\GatewaySettlementRequest;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Finance\FinanceDocumentService;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB,Schema};

class GatewaySettlementApprovalService extends FinanceDocumentService
{
    protected function action(): string {return Actions::GATEWAY_SETTLEMENT;}
    protected function permission(): string {return 'update';}
    protected function model(): string {return GatewaySettlementRequest::class;}
    protected function ready(): void {parent::ready();if(!Schema::hasTable('gateway_settlement_requests'))$this->fail('Run Phase 4C migration.');}
    protected function rules(): array {return ['gateway_payment_id'=>'required|integer|min:1','fee'=>'required|numeric|decimal:0,2|min:0|max:99999999','reference'=>'required|string|max:100'];}
    protected function submissionLocation(Business $b,BusinessUser $actor,array $data): array
    {
        $gp=$this->gateway($b,(int)$data['gateway_payment_id']);
        return app(SalesLocation::class)->target($b,$actor,'orders',(int)$gp->order_id);
    }
    private function gateway(Business $b,int $id): GatewayPayment
    {
        $gp=GatewayPayment::where('business_id',$b->id)->whereNull('deleted_at')->where('status','paid')->lockForUpdate()->findOrFail($id);
        if($gp->settled_at||DB::table('journals')->where('business_id',$b->id)->where('source_type','gateway_settlement')->where('source_id',$id)->exists())$this->fail('Gateway payment already settled.','settlement');
        return $gp;
    }
    protected function createDocument(Business $b,array $data,array $identity): Model
    {
        $gp=$this->gateway($b,(int)$data['gateway_payment_id']);$gross=$this->positive($gp->amount);$fee=round((float)$data['fee'],2);
        if($fee>$gross)$this->fail('Fee cannot exceed amount.','fee');
        if(GatewaySettlementRequest::where('business_id',$b->id)->whereNull('deleted_at')->where('gateway_payment_id',$gp->id)->where('approval_status','Pending')->exists())$this->fail('Settlement already awaiting approval.');
        return GatewaySettlementRequest::create($identity+['gateway_payment_id'=>$gp->id,'gross'=>$gross,'fee'=>$fee,'reference'=>$data['reference']]);
    }
    private function entries(Model $doc): array
    {
        $gross=$this->positive($doc->gross);$fee=round((float)$doc->fee,2);if($fee<0||$fee>$gross)$this->fail('Invalid gateway fee.','fee');
        $entries=['1100'=>[round($gross-$fee,2),0],'1150'=>[0,$gross]];if($fee>0)$entries['6200']=[$fee,0];return $entries;
    }
    public function snapshot(Business $b,int $id): array
    {
        $doc=$this->document($b,$id);$gp=$this->gateway($b,(int)$doc->gateway_payment_id);$lines=[];
        foreach($this->entries($doc) as $code=>[$d,$c])$lines[]=['account'=>(string)$code,'debit'=>$this->money($d),'credit'=>$this->money($c)];
        return $this->review($b,$doc,'Gateway settlement '.$gp->tran_id,$doc->reference,$doc->gross,['order_id'=>(int)$gp->order_id,'gateway_payment_id'=>(int)$gp->id,'gross'=>$this->money($doc->gross),'fee'=>$this->money($doc->fee),'net'=>$this->money($doc->gross-$doc->fee),'bank_reference'=>$doc->reference],$lines)+app(SalesLocation::class)->snapshot($doc);
    }
    protected function validateDocument(Business $b,Model $doc): void
    {
        $gp=$this->gateway($b,(int)$doc->gateway_payment_id);$this->entries($doc);
        $order=Order::where('business_id',$b->id)->where('channel','online')->whereNull('deleted_at')->lockForUpdate()->findOrFail($gp->order_id);app(SalesLocation::class)->same($b,$doc,$order);
        if($this->money($gp->amount)!==$this->money($doc->gross)||trim((string)$doc->reference)==='')$this->fail('Settlement data changed.');
        // Verify the paid provider record is backed by an actual clearing debit for this order.
        $paid=DB::table('payments')->where('business_id',$b->id)->whereNull('deleted_at')->where('reference_type','order')->where('reference_id',$gp->order_id)->where('direction','in')->where('method','bank')->where('reference_no','SSL:'.$gp->val_id)->where('amount',$gp->amount)->get();
        if(!$gp->val_id||$paid->count()!==1||(int)$paid->first()->branch_id!==(int)$doc->branch_id)$this->fail('Verified gateway payment accounting entry missing or ambiguous.');
        $journal=DB::table('journals')->where('business_id',$b->id)->where('source_type','payment')->where('source_id',$paid->first()->id)->first();
        $clearing=$journal&&(int)$journal->branch_id===(int)$doc->branch_id?DB::table('journal_lines as l')->join('accounts as a','a.id','=','l.account_id')->where('l.business_id',$b->id)->where('a.business_id',$b->id)->where('l.journal_id',$journal->id)->where('a.code','1150')->selectRaw('SUM(l.debit-l.credit) AS total')->value('total'):0;
        if($this->money($clearing)!==$this->money($doc->gross))$this->fail('Gateway clearing journal does not match payment.');
    }
    protected function postDocument(Business $b,Model $doc): void
    {
        $gp=$this->gateway($b,(int)$doc->gateway_payment_id);
        app(Accounting::class)->post($b,'gateway_settlement',$gp->id,'SSLCommerz settlement '.$doc->reference,$this->entries($doc));
        $gp->update(['fee'=>$doc->fee,'settled_at'=>now()]);
    }
}
