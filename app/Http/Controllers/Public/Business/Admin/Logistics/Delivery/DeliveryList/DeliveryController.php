<?php
namespace App\Http\Controllers\Public\Business\Admin\Logistics\Delivery\DeliveryList;
use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;
class DeliveryController extends Controller {
 public function index(Request $r,Access $a){$v=$a->check($r,...[...($r->routeIs('business.admin.logistics.*')?['logistics','delivery','delivery-list']:['ecommerce','online-orders','fulfillment'])] );$v['title']='Order Fulfillment';$v['records']=Lists::page(app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderService::class)->workspace($v['business'],$v['user'])->where('status','!=','draft'),$r,['id'=>'number','order_no'=>'text','customer_name'=>'text','customer_phone'=>'text','total'=>'number','delivery_status'=>'text','tracking_number'=>'text','created_at'=>'date']);$v['pendingDelivery']=\App\Models\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryChangeRequest::where('business_id',$v['business']->id)->whereNull('deleted_at')->where('approval_status','Pending')->whereIn('order_id',$v['records']->pluck('id'))->get()->keyBy('order_id');return view('public.business.admin.retail.delivery.index',$v);}
 public function update(Request $r,string $business,int $record,Access $a){
    $logistics=$r->routeIs('business.admin.logistics.*');$v=$a->check($r,...[...($logistics?['logistics','delivery','delivery-list']:['ecommerce','online-orders','fulfillment']),'update']);
    $data=$r->validate(['request_key'=>'required|uuid','delivery_status'=>'required|in:pending,packed,shipped,delivered','tracking_number'=>'nullable|string|max:120']);
    $service=$logistics?app(\App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\LogisticsDeliveryApprovalService::class):app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryApprovalService::class);
    $doc=$service->submit($v['business'],$v['user'],$data+['order_id'=>$record]);
    return back()->with('success',$doc->posting_status==='posted'?t('Delivery updated.','ডেলিভারি আপডেট।'):t('Delivery change saved for approval.','ডেলিভারি পরিবর্তন অনুমোদনের জন্য সংরক্ষিত।'));
 }
}
