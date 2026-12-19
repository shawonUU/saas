<?php

namespace App\Http\Controllers\Public\Business\Admin\Sales\Returns;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Orders\SaleActionRequest;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\ReturnRequestService;
use App\Services\Public\Business\Admin\Sales\Returns\SalesReturnApprovalService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;

class ReturnController extends Controller
{
    public function index(Request $request,Access $access)
    {
        $view=$access->check($request,'sales','returns');
        $request->validate(['return_id'=>'nullable|integer|min:1']);
        $business=$view['business'];$actor=$view['user'];$location=app(SalesLocation::class);
        $query=$location->scope(SaleReturn::query(),$business,$actor)->whereNull('deleted_at');
        $view['records']=Lists::page((clone $query)->with(['order'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')]),$request,[
            'id'=>'number','order_id'=>'number','amount'=>'number','refunded'=>'number','approval_status'=>'text','posting_status'=>'text','reason'=>'text','created_at'=>'date',
        ]);
        $requests=$location->scope(SaleActionRequest::query(),$business,$actor)->where('kind','refund')->whereNull('deleted_at');
        $view['refundRequests']=(clone $requests)->latest('id')->limit(30)->get();
        $pendingReturnIds=(clone $requests)->where('approval_status','Pending')->where('posting_status','not_posted')->pluck('document_id')->all();
        $options=(clone $query)->posted()->whereColumn('amount','>','refunded')->whereNotIn('id',$pendingReturnIds)
            ->with(['order'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')])->latest('id')->limit(200)->get();
        if(($id=(int)$request->query('return_id'))&&!$options->contains('id',$id)){
            $selected=(clone $query)->posted()->whereNotIn('id',$pendingReturnIds)->with(['order'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')])->find($id);
            if($selected)$options->prepend($selected);
        }
        $refunded=SaleReturn::where('business_id',$business->id)->whereIn('order_id',$options->pluck('order_id'))->whereNull('deleted_at')->posted()
            ->select('order_id')->selectRaw('SUM(refunded) AS total_refunded')->groupBy('order_id')->pluck('total_refunded','order_id');
        $view['refundOptions']=$options->filter(function($return)use($refunded){
            $order=$return->order;
            if(!$order||!in_array($order->status,['confirmed','returned'],true))return false;
            $cash=max(0,round((float)$order->paid-(float)($refunded[$order->id]??0)-max(0,(float)$order->total-(float)$order->credited),2));
            $return->setAttribute('refundable_now',max(0,min($cash,round((float)$return->amount-(float)$return->refunded,2))));
            return $return->refundable_now>0;
        });
        $view['permissions']=$access->permissions($view,'sales','returns');
        $view['title']=t('Returns and refunds','রিটার্ন ও রিফান্ড');
        return view('public.business.admin.sales.returns.index',$view);
    }

    public function create(Request $request,Access $access)
    {
        $view=$access->check($request,'sales','returns',null,'create');
        $request->validate(['order_id'=>'nullable|integer|min:1']);
        $business=$view['business'];
        $query=app(SalesLocation::class)->scope(Order::query(),$business,$view['user'])->whereNull('deleted_at')->where('status','confirmed')
            ->where(fn($q)=>$q->whereNull('posting_status')->orWhere(fn($posted)=>$posted->where('posting_status','posted')->where('approval_status','Approved')))
            ->where(fn($q)=>$q->whereIn('delivery_status',['delivered','returned'])->orWhere(fn($counter)=>$counter->where('channel','!=','online')->where(fn($type)=>$type->whereNull('service_type')->orWhere('service_type','!=','delivery'))))
            ->whereHas('items',fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')->whereColumn('quantity','>','returned_quantity')->where(fn($x)=>$x->whereNull('kitchen_status')->orWhere('kitchen_status','!=','void')))
            ->with(['items'=>fn($q)=>$q->where('business_id',$business->id)->whereNull('deleted_at')->where(fn($x)=>$x->whereNull('kitchen_status')->orWhere('kitchen_status','!=','void'))->with(['variant'=>fn($v)=>$v->where('business_id',$business->id)->with('product')])]);
        $orders=(clone $query)->latest('id')->limit(200)->get();
        $selected=(int)$request->old('order_id',$request->query('order_id',0));
        if($selected&&!$orders->contains('id',$selected)){
            $order=(clone $query)->findOrFail($selected);$orders->prepend($order);
        }
        $reserved=app(ReturnRequestService::class)->reserved((int)$business->id,$orders->pluck('id')->map(fn($id)=>(int)$id)->all());
        $view+=['orders'=>$orders,'selectedOrder'=>$selected,'reserved'=>$reserved,'title'=>t('Receive a sales return','বিক্রয় রিটার্ন গ্রহণ')];
        return view('public.business.admin.sales.returns.form',$view);
    }

    public function store(Request $request,Access $access,SalesReturnApprovalService $service)
    {
        $view=$access->check($request,'sales','returns',null,'create');
        $data=$request->validate([
            'request_key'=>'required|uuid','order_id'=>'required|integer|min:1','reason'=>'nullable|string|max:255','received'=>'nullable|boolean',
            'items'=>'required|array|min:1|max:100','items.*.order_item_id'=>'required|integer|distinct',
            'items.*.quantity'=>'required|numeric|min:0|max:999999|decimal:0,3','items.*.restock'=>'nullable|boolean',
        ]);
        $record=$service->submit($view['business'],$view['user'],$data);
        return redirect()->route('business.admin.sales.returns.index',['return_id'=>$record->id])->with('success',$record->posting_status==='posted'
            ?t('Return processed. Review the refundable amount before paying a refund.','রিটার্ন সম্পন্ন হয়েছে। টাকা ফেরত দেওয়ার আগে রিফান্ডের পরিমাণ দেখুন।')
            :t('Return saved for approval. Stock and credit will update after approval.','রিটার্ন অনুমোদনের জন্য সংরক্ষিত। অনুমোদনের পর স্টক ও টাকা সমন্বয় হবে।'));
    }
}
