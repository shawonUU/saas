<?php

namespace App\Http\Controllers\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests;

use App\Http\Controllers\Controller;
use App\Models\Ecommerce\ReturnRequest;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderService;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\ReturnRequestService;
use App\Services\Public\Business\Admin\Sales\Returns\Returns;
use App\Services\Public\Business\Admin\Shared\ListPage;
use Illuminate\Http\Request;

class ReturnRequestController extends Controller
{
    public function index(Request $request,Access $access,OnlineOrderService $orders)
    {
        $view=$access->check($request,'ecommerce','online-orders','return-requests');
        $filters=$request->validate(['status'=>'nullable|in:pending,posted,rejected']);
        $business=$view['business'];
        $query=ReturnRequest::where('business_id',$business->id)->whereNull('deleted_at')->whereIn('order_id',$orders->orderIds($business,$view['user']))
            ->with(['order'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at'),
                'item'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at'),
                'saleReturn'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')]);
        if(!empty($filters['status']))$query->where('status',$filters['status']);
        $view['requests']=ListPage::page($query->latest('id'),$request,['id'=>'number','order_id'=>'number','status'=>'text','reason'=>'text','created_at'=>'date'],'Return Requests');
        $view['permissions']=$access->permissions($view,'ecommerce','online-orders','return-requests');
        $view['returnPermissions']=$access->permissions($view,'sales','returns');
        $view['title']=t('Online return requests','অনলাইন রিটার্ন অনুরোধ');
        return view('public.business.admin.ecommerce.online-orders.returns',$view);
    }

    public function review(Request $request,string $business,int $record,Access $access,ReturnRequestService $service,Returns $returns)
    {
        $view=$access->check($request,'ecommerce','online-orders','return-requests','update');
        $data=$request->validate([
            'decision'=>'required|in:posted,rejected','admin_note'=>'required_if:decision,rejected|nullable|string|max:255',
            'received'=>'required_if:decision,posted|accepted_if:decision,posted','restock'=>'nullable|boolean',
        ]);
        if($data['decision']==='posted')$access->check($request,'sales','returns',null,'create');
        $result=$service->review($view['business'],$record,$view['user']->id,$data,$returns);
        return back()->with('success',$result->status==='pending'
            ?t('Goods received and return submitted for approval.','পণ্য গ্রহণ ও রিটার্ন অনুমোদনের জন্য পাঠানো হয়েছে।')
            :t('Return request reviewed. Credit and refund progress is visible in Sales Returns.','রিটার্ন অনুরোধ পর্যালোচিত হয়েছে। Sales Returns-এ টাকা সমন্বয় ও রিফান্ডের অগ্রগতি দেখুন।'));
    }
}
