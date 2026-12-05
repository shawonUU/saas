<?php
namespace App\Http\Controllers\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests;
use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Sales\Returns\Returns;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\ReturnRequests\ReturnRequestService;
use App\Models\Ecommerce\ReturnRequest;
use Illuminate\Http\Request;
class ReturnRequestController extends Controller {
 public function index(Request $r,Access $a){ $v=$a->check($r,'ecommerce','online-orders','return-requests');$q=ReturnRequest::where('business_id',$v['business']->id)->whereNull('deleted_at')->whereIn('order_id',app(\App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderService::class)->orderIds($v['business'],$v['user']));if(in_array($r->query('status'),['pending','posted','rejected'],true))$q->where('status',$r->query('status'));$v['requests']= \App\Services\Public\Business\Admin\Shared\ListPage::page($q->latest('id'), $r, ['id'=>'number','order_id'=>'number','status'=>'text','created_at'=>'date'], 'Return Requests');$v['title']=t('Return requests','রিটার্ন অনুরোধ');return view('public.business.admin.ecommerce.online-orders.returns',$v); }
 public function review(Request $r,string $business,int $record,Access $a,ReturnRequestService $s,Returns $returns){ $v=$a->check($r,'ecommerce','online-orders','return-requests','update');$data=$r->validate(['decision'=>'required|in:posted,rejected','admin_note'=>'required_if:decision,rejected|nullable|string|max:255','received'=>'required_if:decision,posted|accepted_if:decision,posted']);if($data['decision']==='posted')$a->check($r,'sales','returns', null,'create');$result=$s->review($v['business'],$record,$v['user']->id,$data,$returns);return back()->with('success',$result->status==='pending'?t('Return saved for approval.','রিটার্ন অনুমোদনের জন্য সংরক্ষিত।'):t('Return request reviewed.','রিটার্ন অনুরোধ পর্যালোচিত হয়েছে।')); }
}
