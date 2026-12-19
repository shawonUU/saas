<?php

namespace App\Http\Controllers\Public\Business\Public\Ecommerce\Account\Orders;

use App\Http\Controllers\Controller;
use App\Models\BusinessCustomer;
use App\Models\Ecommerce\CancellationRequest;
use App\Models\Ecommerce\ReturnRequest;
use App\Models\Public\Business\Admin\Sales\Orders\SaleActionRequest;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Models\Retail\CourierShipment;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\CancellationRequestService;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderService;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\ReturnRequestService;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Public\Ecommerce\Account\Orders\OrderProgress;
use App\Services\Public\Business\Public\Ecommerce\Catalog\Products\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrdersController extends Controller
{
    private function context(Request $request): array
    {
        $business=$request->attributes->get('current_business');
        $customer=$request->user('business_customer');
        abort_unless($business && $customer instanceof BusinessCustomer && (int)$customer->business_id===(int)$business->id
            && $customer->is_active && $customer->approval_status==='Approved' && !$customer->deleted_at,403);
        return [$business,$customer];
    }

    public function index(Request $request,OnlineOrderService $service)
    {
        [$business,$customer]=$this->context($request);
        $filters=$request->validate(['q'=>'nullable|string|max:80','delivery'=>['nullable',Rule::in(DeliveryWorkflow::STATES)]]);
        $query=$service->customer($business,$customer->id);
        if(!empty($filters['q']))$query->where('order_no','like','%'.$filters['q'].'%');
        if(!empty($filters['delivery']))$query->where('delivery_status',$filters['delivery']);
        $orders=$query->latest('id')->paginate(12)->withQueryString();
        return view('public.business.public.ecommerce.account.orders',compact('business','customer','orders'));
    }

    public function show(Request $request,string $business,int $order,OnlineOrderService $service,ReturnRequestService $returns)
    {
        [$business,$customer]=$this->context($request);
        $order=$service->customer($business,$customer->id)->with(['items'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')
            ->where(fn($i)=>$i->whereNull('kitchen_status')->orWhere('kitchen_status','!=','void'))])->findOrFail($order);
        $requests=$this->returnRequests($business,$customer,$service)->where('order_id',$order->id)->latest('id')->get();
        $cancellations=CancellationRequest::where('business_id',$business->id)->where('customer_id',$customer->id)
            ->where('order_id',$order->id)->whereNull('deleted_at')->latest('id')->get();
        $canCancel=app(CancellationRequestService::class)->eligible($order,$business);
        $canReturn=$returns->eligible($order);
        $returnable=$canReturn?$returns->available($order):[];
        $shipments=CourierShipment::where('business_id',$business->id)->where('order_id',$order->id)->whereNull('deleted_at')
            ->latest('id')->limit(10)->get(['provider','status','consignment_id','updated_at']);
        $credits=SaleReturn::where('business_id',$business->id)->where('order_id',$order->id)->whereNull('deleted_at')->posted()->get();
        $refunded=round((float)$credits->sum('refunded'),2);
        $refundDue=max(0,round((float)$order->paid-$refunded-max(0,(float)$order->total-(float)$order->credited),2));
        $refundPending=(float)SaleActionRequest::where('business_id',$business->id)->where('kind','refund')->whereIn('document_id',$credits->pluck('id'))
            ->whereNull('deleted_at')->where('approval_status','Pending')->where('posting_status','not_posted')->sum('amount');
        $timeline=OrderProgress::timeline($order);
        return view('public.business.public.ecommerce.account.order',compact(
            'business','customer','order','requests','cancellations','canCancel','canReturn','returnable','shipments','credits','refunded','refundDue','refundPending','timeline'
        ));
    }

    public function requestReturn(Request $request,string $business,int $order,ReturnRequestService $service)
    {
        [$business,$customer]=$this->context($request);
        $data=$request->validate(['order_item_id'=>'required|integer','quantity'=>'required|numeric|min:0.001|max:999999|decimal:0,3','reason'=>'required|string|max:255']);
        $service->submit($business,$customer->id,$order,$data);
        return back()->with('success',t('Return request submitted. The store will arrange receipt and review.','রিটার্ন অনুরোধ পাঠানো হয়েছে। স্টোর পণ্য গ্রহণ ও পর্যালোচনার ব্যবস্থা করবে।'));
    }

    public function receipt(Request $request,string $business,int $order,OnlineOrderService $service)
    {
        [$business,$customer]=$this->context($request);
        $order=$service->customer($business,$customer->id)->with(['items'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')
            ->where(fn($i)=>$i->whereNull('kitchen_status')->orWhere('kitchen_status','!=','void'))])->findOrFail($order);
        return view('public.business.public.ecommerce.account.receipt',compact('business','order'));
    }

    private function returnRequests($business,$customer,OnlineOrderService $service)
    {
        return ReturnRequest::where('business_id',$business->id)->where('customer_id',$customer->id)->whereNull('deleted_at')
            ->whereIn('order_id',$service->customer($business,$customer->id)->select('id'))
            ->with(['item'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at'),
                'saleReturn'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')]);
    }

    public function returns(Request $request,OnlineOrderService $service)
    {
        [$business,$customer]=$this->context($request);
        $requests=$this->returnRequests($business,$customer,$service)->latest('id')->paginate(15);
        return view('public.business.public.ecommerce.account.returns',compact('business','customer','requests'));
    }

    public function cancelRequest(Request $request,string $business,int $order,CancellationRequestService $service)
    {
        [$business,$customer]=$this->context($request);
        $data=$request->validate(['reason'=>'required|string|max:255']);
        $service->submit($business,$customer->id,$order,$data['reason']);
        return back()->with('success',t('Cancellation requested. The order remains active until the store approves it.','বাতিলের অনুরোধ পাঠানো হয়েছে। স্টোর অনুমোদন না দেওয়া পর্যন্ত অর্ডার চালু থাকবে।'));
    }

    public function buyAgain(Request $request,string $business,int $order,OnlineOrderService $service,CatalogService $catalog)
    {
        [$business,$customer]=$this->context($request);
        $record=$service->customer($business,$customer->id)->findOrFail($order);
        $items=$record->items()->where('business_id',$business->id)->whereNull('deleted_at')
            ->where(fn($q)=>$q->whereNull('kitchen_status')->orWhere('kitchen_status','!=','void'))->get();
        $products=$catalog->query($business)->whereHas('variants',fn($q)=>$q->whereIn('id',$items->pluck('variant_id')))->get();
        return view('public.business.public.ecommerce.account.reorder',compact('business','customer','record','items','products'));
    }
}
