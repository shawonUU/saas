<?php

namespace App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Ecommerce\CancellationRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Sales\Orders\CancelSale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CancellationRequestService
{
    public function eligible(Order $order,?Business $business=null): bool
    {
        if($order->channel!=='online'||$order->approval_status!=='Approved')return false;
        $business??=Business::find($order->business_id);
        if(!$business)return false;
        try{app(CancelSale::class)->validate($business,$order);return true;}
        catch(ValidationException){return false;}
    }

    public function submit(Business $business,int $customer,int $id,string $reason): void
    {
        $reason=Validator::make(['reason'=>trim($reason)],['reason'=>'required|string|max:255'])->validate()['reason'];
        DB::transaction(function()use($business,$customer,$id,$reason){
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $order=Order::where('business_id',$business->id)->where('customer_id',$customer)->where('channel','online')
                ->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
            if(!$this->eligible($order,$business))throw ValidationException::withMessages(['order'=>t('This order cannot be cancelled online. Please contact the store.','এই অর্ডার অনলাইনে বাতিল করা যাবে না। স্টোরের সঙ্গে যোগাযোগ করুন।')]);
            if(CancellationRequest::where('business_id',$business->id)->where('order_id',$id)->whereNull('deleted_at')->where('status','pending')->exists()){
                throw ValidationException::withMessages(['order'=>t('A cancellation request is already pending.','বাতিলের একটি অনুরোধ অপেক্ষমাণ আছে।')]);
            }
            CancellationRequest::create(['business_id'=>$business->id,'customer_id'=>$customer,'order_id'=>$id,'reason'=>$reason]);
        });
    }

    public function review(Business $business,int $id,int $admin,array $data,CancelSale $cancel): void
    {
        $actor=BusinessUser::where('business_id',$business->id)->findOrFail($admin);
        app(OnlineCancellationApprovalService::class)->reviewCustomerRequest($business,$actor,$id,$data);
    }
}
