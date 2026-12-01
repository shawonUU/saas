<?php
namespace App\Http\Controllers\Authority\Admin\Businesses\Subscriptions\Assignments;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class AssignmentController extends Controller
{
    public function index(Request $request)
    {
        $query=BusinessSubscription::with(['business','plan'])->latest('id');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'business'=>['relation','business','name'],
            'plan'=>['relation','plan','name'],'status'=>['text','subscription_status'],
            'dates'=>['dates',['starts_at','ends_at']]
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'business.name'=>['label'=>'Business'],'plan.name'=>['label'=>'Plan'],
            'subscription_status'=>['label'=>'Status'],'starts_at'=>['label'=>'Start'],
            'ends_at'=>['label'=>'End']
        ],'Business Subscriptions'))return $response;
        return view('authority.admin.businesses.subscriptions.assignments.index',[
            'records'=>$query->paginate($list->perPage($request,20))->withQueryString(),
            'businesses'=>Business::where('approval_status','Approved')->orderBy('name')->get(),
            'plans'=>SubscriptionPlan::where('is_active',true)->where('approval_status','Approved')->orderBy('name')->get()
        ]);
    }
    public function store(Request $request)
    {
        $data=$request->validate([
            'business_id'=>['required','integer',Rule::exists('businesses','id')->whereNull('deleted_at')],
            'plan_id'=>['required','integer',Rule::exists('subscription_plans','id')->whereNull('deleted_at')],
            'ends_at'=>['nullable','date','after:today'], 'notes'=>['nullable','string','max:2000']
        ]);
        $business=Business::findOrFail($data['business_id']);
        $plan=SubscriptionPlan::findOrFail($data['plan_id']);
        abort_unless($plan->is_active && $plan->approval_status==='Approved' && (int)$plan->business_category_id===(int)$business->category_id,422,'Plan must belong to this business category.');
        DB::transaction(function () use ($business,$plan,$data) {
            // Serialize competing assignments. One active plan per business.
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            BusinessSubscription::where('business_id',$business->id)->where('subscription_status','active')
                ->update(['subscription_status'=>'canceled','canceled_at'=>now(),'is_active'=>false]);
            BusinessSubscription::create(['business_id'=>$business->id,'plan_id'=>$plan->id,
                'subscription_status'=>'active','starts_at'=>now(),'ends_at'=>$data['ends_at']??null,
                'notes'=>$data['notes']??null,'auto_renew'=>false,'is_active'=>true,'approval_status'=>'Approved']);
        });
        return back()->with('success',t('Subscription assigned.','সাবস্ক্রিপশন বরাদ্দ হয়েছে।'));
    }
}
