<?php

namespace App\Http\Controllers\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList;

use App\Http\Controllers\Controller;
use App\Models\Ecommerce\CancellationRequest;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\{OnlineCancellationApprovalService,OnlineOrderApprovalService,OnlineOrderService};
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Shared\ListPage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OnlineOrderController extends Controller
{
    public function index(Request $request,Access $access,OnlineOrderService $service)
    {
        $view=$access->check($request,'ecommerce','online-orders','online-order-list');
        $filters=$request->validate(['q'=>'nullable|string|max:80','delivery'=>['nullable',Rule::in(DeliveryWorkflow::STATES)],'from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $query=$service->workspace($view['business'],$view['user']);
        if(!empty($filters['q']))$query->where(fn($q)=>$q->where('order_no','like','%'.$filters['q'].'%')->orWhere('customer_name','like','%'.$filters['q'].'%')->orWhere('customer_phone','like','%'.$filters['q'].'%'));
        if(!empty($filters['from']))$query->whereDate('created_at','>=',$filters['from']);
        if(!empty($filters['to']))$query->whereDate('created_at','<=',$filters['to']);
        $view['stats']=['all'=>(clone $query)->count(),'pending'=>(clone $query)->whereIn('status',['draft','confirmed'])->whereNotIn('approval_status',['Rejected','Cancelled'])->whereIn('delivery_status',['pending','ready','packed'])->count(),
            'shipped'=>(clone $query)->where('status','confirmed')->where('delivery_status','shipped')->count(),'delivered'=>(clone $query)->whereIn('status',['confirmed','returned'])->where('delivery_status','delivered')->count()];
        if(!empty($filters['delivery']))$query->where('delivery_status',$filters['delivery']);
        $view['orders']=ListPage::page($query->latest('id'),$request,['id'=>'number','order_no'=>'text','customer_name'=>'text','total'=>'number','delivery_status'=>'text','created_at'=>'date','paid'=>'number'],'Online Orders');
        $view['title']=t('Online orders','অনলাইন অর্ডার');
        return view('public.business.admin.ecommerce.online-orders.index',$view);
    }

    public function show(Request $request,string $business,int $order,Access $access,OnlineOrderService $service)
    {
        $view=$access->check($request,'ecommerce','online-orders','online-order-list');$business=$view['business'];
        $view['order']=$service->workspace($business,$view['user'])->with(['items'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')->where(fn($i)=>$i->whereNull('kitchen_status')->orWhere('kitchen_status','!=','void'))])->findOrFail($order);
        $view['cancellations']=CancellationRequest::where('business_id',$business->id)->where('order_id',$order)->whereNull('deleted_at')->latest('id')->get();
        $view['approvalRequest']=ApprovalRequest::where('business_id',$business->id)->where('subject_table','orders')->where('subject_id',(string)$order)->first();
        $view['permissions']=$access->permissions($view,'ecommerce','online-orders','online-order-list');
        $view['salesPermissions']=$access->permissions($view,'sales','orders');
        $view['canOpenSales']=(bool)$view['modules']->firstWhere('slug','sales')?->menus->contains('slug','orders');
        $view['canOpenDelivery']=(bool)$view['modules']->firstWhere('slug','logistics')?->menus->firstWhere('slug','delivery')?->children->contains('slug','delivery-list');
        $view['canOpenReturns']=(bool)$view['modules']->firstWhere('slug','ecommerce')?->menus->firstWhere('slug','online-orders')?->children->contains('slug','return-requests');
        $view['title']=t('Online order details','অনলাইন অর্ডারের বিবরণ');
        return view('public.business.admin.ecommerce.online-orders.show',$view);
    }

    public function submit(Request $request,string $business,int $order,Access $access,OnlineOrderApprovalService $service)
    {
        $view=$access->check($request,'ecommerce','online-orders','online-order-list','update');
        $service->submitExisting($view['business'],$view['user'],$order);
        return back()->with('success',t('Order submitted for approval.','অর্ডার অনুমোদনের জন্য পাঠানো হয়েছে।'));
    }

    public function reviewCancellation(Request $request,string $business,int $record,Access $access,OnlineCancellationApprovalService $service)
    {
        $view=$access->check($request,'ecommerce','online-orders','online-order-list','update');
        $data=$request->validate(['decision'=>'required|in:approved,rejected','admin_note'=>'required_if:decision,rejected|nullable|string|max:255']);
        if($data['decision']==='approved')$access->check($request,'sales','orders',null,'delete');
        $result=$service->reviewCustomerRequest($view['business'],$view['user'],$record,$data);
        return back()->with('success',$result->status==='pending'?t('Cancellation saved for approval.','বাতিলের আবেদন অনুমোদনের জন্য সংরক্ষিত।'):t('Cancellation reviewed.','বাতিলের অনুরোধ পর্যালোচিত হয়েছে।'));
    }
}
