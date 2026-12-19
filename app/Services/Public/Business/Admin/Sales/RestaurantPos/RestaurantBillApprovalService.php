<?php
namespace App\Services\Public\Business\Admin\Sales\RestaurantPos;

use App\Models\{Business,BusinessUser};
use App\Models\Accounts\Payment;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Sales\Orders\Sales;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Services\Public\Business\Admin\Sales\SalesDocumentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB,Validator};

class RestaurantBillApprovalService extends SalesDocumentService
{
    protected function action(): string { return Actions::RESTAURANT_BILL; }
    protected function model(): string { return Order::class; }
    protected function rules(): array { return []; }
    protected function createDocument(Business $business,array $data,array $identity): Model { $this->fail('Save the restaurant check before submitting the bill.'); }
    public function required(Business $business): bool { return app(Actions::class)->configuredWorkflow($business,$this->action())!==null; }
    public function submitBill(Business $business,BusinessUser $actor,int $id,array $data): Order
    {
        $data=Validator::make($data,['version'=>'required|integer|min:1','expected_total'=>'required|numeric|min:0|max:999999999999|decimal:0,2','request_key'=>'required|uuid','payment_mode'=>'required|in:full,partial,due','payment_method'=>'required|in:cash,bank,card,mobile,other','payment_method_id'=>'nullable|integer|min:1','tendered'=>'required|numeric|min:0|max:999999999999|decimal:0,2','payment_reference'=>'nullable|string|max:255'])->validate();
        return DB::transaction(function()use($business,$actor,$id,$data){
            $this->approval->lockBusiness($business);$this->approval->authorize($business,$actor,$this->action(),'create');
            $pos=app(RestaurantPosService::class);$order=$pos->find($business,$id,true,$actor);
            $hash=hash('sha256',json_encode([$this->action(),(int)$actor->id,$data],JSON_THROW_ON_ERROR));
            if($order->approval_input!==null){if($order->request_hash!==$hash)$this->fail('This bill has already been submitted. Reload its status.');return $order;}
            $requiresApproval=$this->required($business);
            if(!$requiresApproval && $order->branch_id===null)return $pos->checkout($business,$id,$data);
            app(SalesLocation::class)->identity($business,$order);
            $this->ready();$pos->checkVersion($order,(int)$data['version']);
            if($order->status!=='draft'||$order->restaurant_closed_at||$order->posting_status!==null)$this->fail('Only an open draft check may be submitted.');
            if($requiresApproval&&($data['payment_mode']!=='due'||(float)$data['tendered']!==0.0))$this->fail('Do not collect money before bill approval. Select Due.','payment_mode');
            if($requiresApproval&&(!$order->customer_id||!DB::table('business_customers')->where('business_id',$business->id)->where('id',$order->customer_id)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->exists()))$this->fail('Select a registered customer before submitting an approval-required bill.','customer_id');
            // A rejected approval must not leave already-prepared food unbillable. Start approval before dispatch.
            if($requiresApproval&&$order->items()->where('business_id',$business->id)->whereNotIn('kitchen_status',['draft','void'])->exists())$this->fail('This check was already dispatched. Complete existing kitchen checks before enabling restaurant bill approval.');
            if(Payment::where('business_id',$business->id)->where('request_key',$data['request_key'])->exists())$this->fail('Payment reference already used.','request_key');
            $sale=$this->saleData($order);$sale['expected_total']=$data['expected_total'];
            $prepared=app(Sales::class)->prepareRestaurantDocument($business,$order,$sale);
            foreach($prepared['lines'] as $line){$line['item']->update(['cost'=>$line['cost'],'recipe_snapshot'=>$line['recipe'],'price'=>$line['price'],'line_total'=>$line['amount'],'base_price'=>$line['base_price'],'modifier_snapshot'=>$line['modifiers'],'approval_status'=>'Pending']);}
            $t=$prepared['totals'];
            $order->total=$t['total'];
            $payment=$pos->paymentValues($business,$order,$data);
            if($payment['paid']>0 && app(Actions::class)->workflowFor($business,$this->action(),['total'=>$this->money($t['total'])]+app(SalesLocation::class)->snapshot($order)))$this->fail('Do not collect money before bill approval.','payment_mode');
            $paymentMethod=app(Payments::class)->method($business,$data['payment_method'],$data['payment_method_id']??null);
            $order->update(['subtotal'=>$t['subtotal'],'discount'=>$t['discount'],'shipping'=>$t['shipping'],'tax'=>$t['tax'],'total'=>$t['total'],'coupon_code'=>$t['code']?:null,'approval_input'=>json_encode(['sale'=>$sale,'calculation'=>$prepared['snapshot'],'payment'=>$data,'payment_values'=>$payment,'resolved_method'=>$paymentMethod],JSON_THROW_ON_ERROR),'request_hash'=>$hash,'approval_status'=>'Pending','posting_status'=>'not_posted','restaurant_version'=>$order->restaurant_version+1]);
            $this->approval->submit($business,$actor,$this->action(),$id,'create');return $order->fresh();
        });
    }
    private function saleData(Order $order): array { return ['discount'=>(float)$order->discount,'coupon_code'=>$order->coupon_code,'shipping'=>(float)$order->shipping,'tax_id'=>$order->restaurant_tax_id]; }
    public function snapshot(Business $business,int $id): array
    {
        $o=$this->document($business,$id);$input=json_decode((string)$o->approval_input,true,512,JSON_THROW_ON_ERROR);
        $items=$o->items()->where('business_id',$business->id)->orderBy('id')->lockForUpdate()->get()->map(fn($i)=>['id'=>(int)$i->id,'variant_id'=>(int)$i->variant_id,'name'=>$i->name,'quantity'=>(string)$i->quantity,'price'=>$this->money($i->price),'cost'=>number_format((float)$i->cost,5,'.',''),'total'=>$this->money($i->line_total),'base_price'=>$this->money($i->base_price),'modifiers'=>$i->modifier_snapshot??[],'recipe'=>$i->recipe_snapshot??[],'kitchen_status'=>$i->kitchen_status,'kitchen_note'=>$i->kitchen_note,'returned_quantity'=>(string)$i->returned_quantity])->all();
        return ['number'=>$o->order_no,'total'=>$this->money($o->total),'notes'=>$o->restaurant_notes,'customer_id'=>(int)$o->customer_id,'customer_name'=>$o->customer_name,'customer_phone'=>$o->customer_phone,'customer_address'=>$o->customer_address,'service_type'=>$o->service_type,'table_id'=>$o->dining_table_id,'guest_count'=>$o->guest_count,'restaurant_version'=>$o->restaurant_version,'subtotal'=>$this->money($o->subtotal),'discount'=>$this->money($o->discount),'shipping'=>$this->money($o->shipping),'tax'=>$this->money($o->tax),'coupon_code'=>$o->coupon_code,'tax_id'=>$o->restaurant_tax_id,'workflow'=>$o->restaurant_workflow,'items'=>$items,'input'=>$input]+app(SalesLocation::class)->snapshot($o);
    }
    private function prepareSaved(Business $business,Order $o): array
    {
        if($o->order_type!=='restaurant'||$o->status!=='draft'||$o->restaurant_closed_at||(float)$o->paid!==0.0||(float)$o->credited!==0.0)$this->fail('Restaurant bill no longer eligible.');
        app(SalesLocation::class)->identity($business,$o);
        if($o->customer_id&&!DB::table('business_customers')->where('business_id',$business->id)->where('id',$o->customer_id)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->exists())$this->fail('Original customer is unavailable.','customer_id');
        if($o->dining_table_id && !DB::table('config_dining_tables')->where('business_id',$business->id)->where('id',$o->dining_table_id)->when($o->branch_id,fn($q)=>$q->where('branch_id',$o->branch_id))->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->exists())$this->fail('Original dining table is unavailable.');
        $input=json_decode((string)$o->approval_input,true,512,JSON_THROW_ON_ERROR);
        $prepared=app(Sales::class)->prepareRestaurantDocument($business,$o,$input['sale']);
        if(json_encode($prepared['snapshot'],JSON_THROW_ON_ERROR)!==json_encode($input['calculation'],JSON_THROW_ON_ERROR))$this->fail('Restaurant prices, costs or recipe changed. Reject/cancel and create a new check.');
        // Legacy pending restaurant requests must be resolved before installing this patch.
        if(!isset($input['payment'],$input['payment_values'],$input['resolved_method']))$this->fail('Missing bill payment snapshot. Cancel and resubmit using the original source.');
        $payment=app(RestaurantPosService::class)->paymentValues($business,$o,$input['payment']);
        if($payment!=$input['payment_values']||app(Payments::class)->method($business,$input['payment']['payment_method'],$input['payment']['payment_method_id']??null)!==$input['resolved_method'])$this->fail('Payment terms or method changed. Review the bill again.');
        if($payment['paid']>0&&Payment::where('business_id',$business->id)->where('request_key',$input['payment']['request_key'])->exists())$this->fail('Payment reference already used.','request_key');
        return [$input['sale'],$prepared,$input['payment'],$payment];
    }
    protected function validateDocument(Business $business,Model $document): void { $this->prepareSaved($business,$document); }
    protected function postDocument(Business $business,Model $document): void
    {
        [$data,$prepared,$input,$payment]=$this->prepareSaved($business,$document);
        app(Sales::class)->postDocument($business,$document,$data,$prepared);
        if($payment['paid']>0)app(Payments::class)->payOrder($business,$document,$payment['paid'],$input['payment_method'],(string)($input['payment_reference']??''),$input['request_key'],$input['payment_method_id']??null);
        app(RestaurantPosService::class)->finishApprovedBill($business,(int)$document->id,$payment);
    }
    public function completeApproval(Business $business,int $id,int $actor,string $decision,ApprovalEngine $engine): void
    {
        parent::completeApproval($business,$id,$actor,$decision,$engine);
        if($decision!=='Approved')$this->document($business,$id)->increment('restaurant_version');
    }
}
