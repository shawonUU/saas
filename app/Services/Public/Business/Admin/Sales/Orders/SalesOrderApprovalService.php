<?php
namespace App\Services\Public\Business\Admin\Sales\Orders;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Models\Public\Business\Admin\Sales\Orders\{Order,OrderItem};
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Sales\SalesDocumentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SalesOrderApprovalService extends SalesDocumentService
{
    protected function action(): string { return Actions::SALE; }
    protected function channel(): string { return 'admin'; }
    protected function orderType(): string { return 'standard'; }
    protected function pricingChannel(): string { return $this->orderType()==='retail_pos'?'pos':$this->channel(); }
    protected function submissionLocation(Business $business,BusinessUser $actor,array $data): array
    {
        if($this->channel()!=='admin')return [];
        $warehouse=app(SalesLocation::class)->choose($business,$actor,isset($data['warehouse_id'])?(int)$data['warehouse_id']:null);
        return ['branch_id'=>(int)$warehouse->branch_id,'warehouse_id'=>(int)$warehouse->id];
    }
    protected function model(): string { return Order::class; }
    protected function rules(): array
    {
        return ['warehouse_id'=>'nullable|integer|min:1','service_type'=>'nullable|in:counter,takeaway,delivery','customer_id'=>'nullable|integer|min:1','customer_name'=>'nullable|string|max:255','customer_phone'=>'nullable|string|max:40','customer_address'=>'nullable|string|max:2000',
            'items'=>'required|array|min:1|max:100','items.*.variant_id'=>'required|integer|distinct','items.*.quantity'=>'required|numeric|decimal:0,3|min:0.001|max:999999',
            'discount'=>'nullable|numeric|min:0|max:999999999999','coupon_code'=>'nullable|string|max:50','tax_id'=>'nullable|integer','shipping'=>'nullable|numeric|min:0|max:999999999999',
            'pay_amount'=>'nullable|numeric|min:0|decimal:0,2|max:999999999999','payment_method'=>'nullable|in:cash,bank','payment_reference'=>'nullable|string|max:255'];
    }
    protected function normalized(Business $business,array $data): array
    {
        if(!empty($data['_order_workflow_version'])&&($data['service_type']??'counter')!=='delivery')$data['shipping']=0;
        if(!empty($data['customer_id'])){
            $customer=DB::table('business_customers')->where('business_id',$business->id)->where('id',$data['customer_id'])->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->first();
            if(!$customer)$this->fail('Customer is unavailable.','customer_id');
            if(($data['service_type']??null)==='delivery'){
                // The account holder and parcel recipient need not be the same person.
                foreach(['customer_name'=>'name','customer_phone'=>'phone','customer_address'=>'address'] as $field=>$profile){
                    if(trim((string)($data[$field]??''))==='')$data[$field]=$customer->{$profile}??null;
                }
            }else{
                $data['customer_name']=$customer->name;$data['customer_phone']=$customer->phone;
            }
        }
        return $data;
    }
    protected function payment(Business $business,array $data,array $totals,bool $checkPolicy=true): array
    {
        $amount=round((float)($data['pay_amount']??0),2);
        if($amount<0 || $amount>$totals['total'])$this->fail('Payment exceeds order total.','pay_amount');
        $registry=app(Actions::class);$workflow=$checkPolicy?$registry->workflowFor($business,$this->action(),['total'=>number_format((float)$totals['total'],2,'.','')]+array_intersect_key($data,array_flip(['branch_id','warehouse_id']))):null;
        if($workflow&&$amount>0)$this->fail('Approval-required sales must not collect payment before approval. Use zero received and collect after posting.','pay_amount');
        if($workflow&&empty($data['customer_id']))$this->fail('Choose a registered customer for a sale awaiting approval.','customer_id');
        $data['pay_amount']=$amount;$data['payment_method']=$data['payment_method']??'cash';
        if($amount>0)app(\App\Services\Public\Business\Admin\Finance\Payments::class)->method($business,$data['payment_method']);
        return $data;
    }
    protected function createDocument(Business $business,array $data,array $identity): Model
    {
        if(isset($identity['warehouse_id'])){$data['warehouse_id']=$identity['warehouse_id'];$data['branch_id']=$identity['branch_id'];}else unset($data['warehouse_id'],$data['branch_id']);
        // Only persisted source is online/admin. POS remains an operational order type.
        $data['_order_workflow_version']=1;
        $data['service_type']=$this->channel()==='online'?'delivery':($data['service_type']??'counter');
        $data=$this->normalized($business,$data);$this->validateFulfillment($data);
        $prepared=app(Sales::class)->prepareDocument($business,$data,$this->pricingChannel());$t=$prepared['totals'];$data=$this->payment($business,$data,$t);
        $order=Order::create($identity+['order_no'=>getGenerateCode(Order::where('business_id',$business->id),'order_no','SO'),'channel'=>$this->channel(),'order_type'=>$this->orderType(),'service_type'=>$data['service_type'],'status'=>'draft','customer_id'=>$data['customer_id']??null,
            'customer_name'=>$data['customer_name']??null,'customer_phone'=>$data['customer_phone']??null,'customer_address'=>$data['customer_address']??null,'subtotal'=>$t['subtotal'],'discount'=>$t['discount'],'shipping'=>$t['shipping'],'tax'=>$t['tax'],'total'=>$t['total'],'coupon_code'=>$t['code']?:null,'paid'=>0,'credited'=>0,
            'approval_input'=>json_encode(['data'=>$data,'calculation'=>$prepared['snapshot']],JSON_THROW_ON_ERROR)]);
        foreach($prepared['snapshot']['items'] as $line) OrderItem::create(['business_id'=>$business->id,'order_id'=>$order->id,'variant_id'=>$line['variant_id'],'name'=>$line['name'],'quantity'=>$line['quantity'],'price'=>$line['price'],'cost'=>$line['cost'],'line_total'=>$line['total'],'recipe_snapshot'=>$line['recipe'],'returned_quantity'=>0,'approval_status'=>'Pending']);
        return $order;
    }
    private function input(Model $order): array {return json_decode((string)$order->approval_input,true,512,JSON_THROW_ON_ERROR);}
    private function recipeSnapshot(array $rows): array
    {
        return array_map(fn($r)=>['ingredient_variant_id'=>(int)$r['ingredient_variant_id'],'quantity'=>number_format((float)$r['quantity'],3,'.',''),'cost'=>number_format((float)$r['cost'],2,'.','')],$rows);
    }
    public function snapshot(Business $business,int $id): array
    {
        $order=$this->document($business,$id);$input=$this->input($order);$data=$input['data'];
        $items=$order->items()->where('business_id',$business->id)->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get()->map(fn($i)=>['id'=>(int)$i->id,'variant_id'=>(int)$i->variant_id,'name'=>$i->name,'quantity'=>number_format((float)$i->quantity,3,'.',''),'price'=>$this->money($i->price),'cost'=>number_format((float)$i->cost,5,'.',''),'total'=>$this->money($i->line_total),'recipe'=>$this->recipeSnapshot($i->recipe_snapshot??[]),'returned_quantity'=>number_format((float)$i->returned_quantity,3,'.','')])->all();
        // Preserve the frozen shape of already-pending POS approvals made before the channel migration.
        $legacy=empty($data['_order_workflow_version']);
        $snapshot=['number'=>$order->order_no,'total'=>$this->money($order->total),'notes'=>$order->customer_name,'customer_id'=>(int)$order->customer_id,'customer_phone'=>$order->customer_phone,'customer_address'=>$order->customer_address,'channel'=>$legacy&&$order->order_type==='retail_pos'?'pos':$order->channel,'subtotal'=>$this->money($order->subtotal),'discount'=>$this->money($order->discount),'shipping'=>$this->money($order->shipping),'tax'=>$this->money($order->tax),'coupon_code'=>$order->coupon_code,'requested_payment'=>$this->money($data['pay_amount']??0),'payment_method'=>$data['payment_method']??'cash','items'=>$items,'input'=>$input]+app(SalesLocation::class)->snapshot($order);
        if(!$legacy)$snapshot+=['order_type'=>$order->order_type,'service_type'=>$order->service_type];
        return $snapshot;
    }
    private function prepareSaved(Business $business,Model $order): array
    {
        if($order->channel!==$this->channel()||$order->order_type!==$this->orderType()||$order->status!=='draft'||(float)$order->paid!==0.0||(float)$order->credited!==0.0)$this->fail('Sale is not awaiting posting.');
        $input=$this->input($order);$data=$this->normalized($business,$input['data']);
        if(!empty($data['_order_workflow_version'])){
            $this->validateFulfillment($data);
            if($order->service_type!==$data['service_type'])$this->fail('Saved fulfillment method changed.');
        }
        if(in_array($this->channel(),['admin','online'],true)){
            $location=app(SalesLocation::class)->identity($business,$order);
            if(!$location['warehouse_id']||$location['warehouse_id']!==($data['warehouse_id']??null)||$location['branch_id']!==($data['branch_id']??null))$this->fail('Saved sale location changed.');
        }
        $prepared=app(Sales::class)->prepareDocument($business,$data,$this->pricingChannel());$data=$this->payment($business,$data,$prepared['totals'],false);
        // JSON round trip normalizes numeric recipe values the same way as the persisted snapshot.
        if(json_encode($prepared['snapshot'],JSON_THROW_ON_ERROR)!==json_encode($input['calculation'],JSON_THROW_ON_ERROR)||json_encode($data,JSON_THROW_ON_ERROR)!==json_encode($input['data'],JSON_THROW_ON_ERROR))$this->fail('Price, customer, recipe, tax or cost changed. Cancel and resubmit.');
        $snap=$this->snapshot($business,(int)$order->id);$totals=$input['calculation']['totals'];
        foreach(['subtotal','discount','shipping','tax','total'] as $key)if($snap[$key]!==$this->money($totals[$key]))$this->fail('Saved sale totals do not match the approved calculation.');
        foreach(['customer_id','customer_name','customer_phone','customer_address'] as $key)if((string)($order->{$key}??'')!==(string)($data[$key]??''))$this->fail('Saved customer details changed.');
        if((string)$order->coupon_code!==(string)$totals['code'])$this->fail('Saved coupon changed.');
        $lines=$input['calculation']['items'];if(count($snap['items'])!==count($lines))$this->fail('Saved sale items changed.');
        foreach($snap['items'] as $i=>$saved){$line=$lines[$i];foreach(['variant_id','name','quantity','price','cost','total'] as $key)if($saved[$key]!==$line[$key])$this->fail('Saved sale item changed.');if($saved['recipe']!==$this->recipeSnapshot($line['recipe'])||$saved['returned_quantity']!=='0.000')$this->fail('Saved sale recipe or returned quantity changed.');}
        return [$data,$prepared];
    }
    protected function validateDocument(Business $business,Model $document): void {$this->prepareSaved($business,$document);}
    private function validateFulfillment(array $data): void
    {
        if(!in_array($data['service_type']??null,['counter','takeaway','delivery'],true))$this->fail(t('Choose how this order will be fulfilled.','অর্ডারটি কীভাবে দেওয়া হবে নির্বাচন করুন।'),'service_type');
        if(($data['service_type']??null)==='delivery'){
            foreach(['customer_name','customer_phone','customer_address'] as $field){
                if(trim((string)($data[$field]??''))==='')$this->fail(t('Delivery needs a customer name, phone number and address.','ডেলিভারির জন্য গ্রাহকের নাম, ফোন নম্বর ও ঠিকানা প্রয়োজন।'),$field);
            }
        }
    }
    protected function postDocument(Business $business,Model $document): void
    {
        [$data,$prepared]=$this->prepareSaved($business,$document);
        app(Sales::class)->postDocument($business,$document,$data,$prepared);
    }
}
