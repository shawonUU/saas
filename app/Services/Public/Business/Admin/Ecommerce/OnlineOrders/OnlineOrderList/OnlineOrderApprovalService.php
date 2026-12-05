<?php
namespace App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\{PrimaryWarehouseAvailability,SalesLocation};
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Sales\Orders\{Sales,SalesOrderApprovalService};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB,Validator};

/** Public customers are not impersonated as staff. Staff submits the saved COD document. */
class OnlineOrderApprovalService extends SalesOrderApprovalService
{
    protected function action(): string { return Actions::ONLINE_ORDER; }
    protected function channel(): string { return 'online'; }
    protected function permission(): string { return 'update'; }
    public function required(Business $business): bool { return app(Actions::class)->configuredWorkflow($business,$this->action())!==null; }
    protected function rules(): array { return parent::rules()+['customer_email'=>'nullable|email|max:255','payment_choice'=>'required|in:cod','shipping_method_id'=>'nullable|integer','district'=>'nullable|string|max:100','city'=>'nullable|string|max:100','marketing_opt_in'=>'nullable|boolean']; }
    protected function normalized(Business $business,array $data): array
    {
        // Preserve checkout contact details; only verify the optional signed-in customer identity.
        if(!empty($data['customer_id']) && !DB::table('business_customers')->where('business_id',$business->id)->where('id',$data['customer_id'])->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->exists()) $this->fail('Customer is unavailable.','customer_id');
        return $data;
    }
    protected function payment(Business $business,array $data,array $totals,bool $checkPolicy=true): array
    {
        if(($data['payment_choice']??null)!=='cod' || (float)($data['pay_amount']??0)!==0.0) $this->fail('Approval-required online orders support COD only. No payment may be collected yet.','payment_choice');
        $data['pay_amount']=0;$data['payment_method']='cash';return $data;
    }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        $order=parent::createDocument($business,$data,$identity);
        $order->update(['customer_email'=>$data['customer_email']??null]);return $order;
    }
    public function snapshot(Business $business,int $id): array
    {
        $snapshot=parent::snapshot($business,$id);$order=$this->document($business,$id);
        $snapshot['customer_email']=$order->customer_email;$snapshot['payment_choice']='cod';
        $snapshot['delivery_status']=$order->delivery_status;$snapshot['tracking_number']=$order->tracking_number;
        return $snapshot;
    }
    protected function validateDocument(Business $business,Model $document): void
    {
        $input=json_decode((string)$document->approval_input,true,512,JSON_THROW_ON_ERROR);
        if((string)$document->customer_email!==(string)($input['data']['customer_email']??'') || $document->delivery_status!=='pending' || $document->tracking_number) $this->fail('Online order contact or fulfillment changed.');
        parent::validateDocument($business,$document);
    }
    public function checkout(Business $business,array $data): Order
    {
        unset($data['branch_id'],$data['warehouse_id']);
        return DB::transaction(function()use($business,$data){
            $this->approval->lockBusiness($business);
            $key=(string)($data['request_key']??'');
            $existing=Order::where('business_id',$business->id)->where('request_key',$key)->lockForUpdate()->first();
            if($existing && $existing->approval_input!==null){
                $valid=Validator::make($data,['request_key'=>'required|uuid']+$this->rules())->validate();
                $hash=hash('sha256',json_encode([$this->action(),$valid],JSON_THROW_ON_ERROR));
                if($existing->channel!=='online' || $existing->request_hash!==$hash || $existing->deleted_at)$this->fail('Checkout reference already used with different data.','request_key');
                return $existing;
            }
            if($existing&&$existing->channel==='online'&&$existing->posting_status==='posted'&&$existing->approval_input===null){
                $hash=hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
                if($existing->deleted_at||$existing->request_hash!==$hash)$this->fail('Checkout reference already used with different data.','request_key');
                return $existing;
            }
            if(!$this->required($business)) return app(Sales::class)->create($business,$data,'online');
            $this->ready();
            if($existing)$this->fail('This checkout reference has already been used.','request_key');
            if(($data['payment_choice']??null)!=='cod')$this->fail('Online prepayment is unavailable while order approval is enabled. Choose COD.','payment_choice');
            $valid=Validator::make($data,['request_key'=>'required|uuid']+$this->rules())->validate();
            if(empty($valid['customer_name'])||empty($valid['customer_phone'])||empty($valid['customer_address']))$this->fail('Name, phone and address are required.','customer_address');
            $hash=hash('sha256',json_encode([$this->action(),$valid],JSON_THROW_ON_ERROR));
            $location=app(PrimaryWarehouseAvailability::class)->location($business);
            $order=$this->createDocument($business,$valid,['business_id'=>$business->id,'request_key'=>$key,'request_hash'=>$hash,'approval_status'=>'Pending','posting_status'=>'not_posted']+$location);
            // No ApprovalRequest until an authorized BusinessUser submits this guest/customer document.
            return $order->fresh();
        });
    }
    public function submitExisting(Business $business,BusinessUser $actor,int $id): Order
    {
        return DB::transaction(function()use($business,$actor,$id){
            $this->approval->lockBusiness($business);$this->approval->authorize($business,$actor,$this->action(),'update');
            $order=$this->document($business,$id);
            app(SalesLocation::class)->target($business,$actor,'orders',$id);
            if($order->channel!=='online'||$order->approval_input===null||$order->approval_status!=='Pending'||$order->posting_status!=='not_posted')$this->fail('Only an unposted online approval document may be submitted.');
            $existing=ApprovalRequest::where('business_id',$business->id)->where('subject_table','orders')->where('subject_id',(string)$id)->first();
            if($existing){if($existing->action_key!==$this->action())$this->fail('Document belongs to a different approval action.');return $order;}
            if(!$this->required($business))$this->fail('Restore the required online order workflow before submitting this saved order.');
            $this->approval->submit($business,$actor,$this->action(),$id,'update');return $order->fresh();
        });
    }
}
