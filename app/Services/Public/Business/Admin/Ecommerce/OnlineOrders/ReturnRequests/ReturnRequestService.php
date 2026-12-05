<?php
namespace App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests;
use App\Models\Ecommerce\ReturnRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Business;
use App\Services\Public\Business\Admin\Sales\Returns\Returns;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class ReturnRequestService {
 public function submit(Business $b,int $customer,int $orderId,array $data){
 return DB::transaction(function()use($b,$customer,$orderId,$data){
 Business::whereKey($b->id)->lockForUpdate()->firstOrFail();
 $order=Order::where('business_id',$b->id)->where('customer_id',$customer)->where('channel','online')->lockForUpdate()->findOrFail($orderId);
 abort_unless($order->status==='confirmed' && $order->delivery_status==='delivered' && !$order->deleted_at && ($order->posting_status===null||($order->posting_status==='posted'&&$order->approval_status==='Approved')),422,t('Only delivered orders can be returned.','শুধু ডেলিভারি হওয়া অর্ডার ফেরত দেওয়া যাবে।'));
 $item=$order->items()->where('business_id',$b->id)->findOrFail($data['order_item_id']);
 $pending=ReturnRequest::where('business_id',$b->id)->where('order_item_id',$item->id)->where('status','pending')->whereNull('deleted_at')->sum('quantity');
 if(round((float)$data['quantity'],3)>round($item->quantity-$item->returned_quantity-$pending,3))throw ValidationException::withMessages(['quantity'=>t('Quantity exceeds the remaining returnable quantity.','ফেরতযোগ্য পরিমাণের চেয়ে বেশি।')]);
 return ReturnRequest::create(['business_id'=>$b->id,'customer_id'=>$customer,'order_id'=>$order->id,'order_item_id'=>$item->id,'quantity'=>$data['quantity'],'reason'=>$data['reason']]);
 });}
 public function review(Business $b,int $id,int $admin,array $data,Returns $returns){
 $actor=\App\Models\BusinessUser::where('business_id',$b->id)->findOrFail($admin);
 return app(OnlineReturnApprovalService::class)->reviewCustomerRequest($b,$actor,$id,$data);
 }
}
