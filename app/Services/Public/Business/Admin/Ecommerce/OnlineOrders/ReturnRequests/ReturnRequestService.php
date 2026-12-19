<?php

namespace App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Ecommerce\ReturnRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Sales\Returns\Returns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReturnRequestService
{
    public function eligible(Order $order): bool
    {
        return !$order->deleted_at && $order->channel==='online' && $order->status==='confirmed'
            && $order->delivery_status==='delivered' && $order->approval_status==='Approved'
            && in_array($order->posting_status,[null,'posted'],true);
    }

    /** Review quantities reserve sold units without changing stock or giving credit. */
    public function available(Order $order): array
    {
        $reserved=$this->reserved((int)$order->business_id,[(int)$order->id]);
        $available=[];
        foreach($order->items()->where('business_id',$order->business_id)->whereNull('deleted_at')
            ->where(fn($q)=>$q->whereNull('kitchen_status')->orWhere('kitchen_status','!=','void'))->get() as $item){
            $available[$item->id]=max(0,round((float)$item->quantity-(float)$item->returned_quantity-(float)($reserved[$item->id]??0),3));
        }
        return $available;
    }

    public function reserved(int $businessId,array $orderIds): array
    {
        if(!$orderIds)return [];
        $pending=ReturnRequest::where('business_id',$businessId)->whereIn('order_id',$orderIds)
            ->whereNull('deleted_at')->where('status','pending')->whereNull('sale_return_id')
            ->select('order_item_id')->selectRaw('SUM(quantity) AS quantity')->groupBy('order_item_id')->pluck('quantity','order_item_id');
        $submitted=DB::table('return_items as i')->join('returns as r',fn($j)=>$j->on('r.id','=','i.return_id')->on('r.business_id','=','i.business_id'))
            ->where('r.business_id',$businessId)->whereIn('r.order_id',$orderIds)->whereNull('r.deleted_at')->whereNull('i.deleted_at')
            ->where('r.approval_status','Pending')->where('r.posting_status','not_posted')
            ->select('i.order_item_id')->selectRaw('SUM(i.quantity) AS quantity')->groupBy('i.order_item_id')->pluck('quantity','i.order_item_id');
        $reserved=$pending->map(fn($quantity)=>(float)$quantity)->all();
        foreach($submitted as $id=>$quantity)$reserved[$id]=($reserved[$id]??0)+(float)$quantity;
        return $reserved;
    }

    public function submit(Business $business,int $customer,int $orderId,array $data): ReturnRequest
    {
        $data=Validator::make($data,[
            'order_item_id'=>'required|integer|min:1','quantity'=>'required|numeric|decimal:0,3|min:0.001|max:999999',
            'reason'=>'required|string|max:255',
        ])->validate();
        return DB::transaction(function()use($business,$customer,$orderId,$data){
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $order=Order::where('business_id',$business->id)->where('customer_id',$customer)->where('channel','online')
                ->whereNull('deleted_at')->lockForUpdate()->findOrFail($orderId);
            if(!$this->eligible($order))throw ValidationException::withMessages(['order'=>t('Only delivered orders can be returned.','শুধু ডেলিভারি হওয়া অর্ডার ফেরত দেওয়া যাবে।')]);
            $item=$order->items()->where('business_id',$business->id)->whereNull('deleted_at')
                ->where(fn($q)=>$q->whereNull('kitchen_status')->orWhere('kitchen_status','!=','void'))->lockForUpdate()->findOrFail($data['order_item_id']);
            $quantity=round((float)$data['quantity'],3);
            if($quantity>($this->available($order)[$item->id]??0))throw ValidationException::withMessages(['quantity'=>t('Quantity exceeds the remaining returnable quantity, including pending requests.','অপেক্ষমাণ আবেদনসহ ফেরতযোগ্য পরিমাণের চেয়ে বেশি।')]);
            return ReturnRequest::create([
                'business_id'=>$business->id,'customer_id'=>$customer,'order_id'=>$order->id,'order_item_id'=>$item->id,
                'quantity'=>$quantity,'reason'=>trim($data['reason']),'restock'=>true,
            ]);
        });
    }

    public function review(Business $business,int $id,int $admin,array $data,Returns $returns): ReturnRequest
    {
        $actor=BusinessUser::where('business_id',$business->id)->findOrFail($admin);
        return app(OnlineReturnApprovalService::class)->reviewCustomerRequest($business,$actor,$id,$data);
    }
}
