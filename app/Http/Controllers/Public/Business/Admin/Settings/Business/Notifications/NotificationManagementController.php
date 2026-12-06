<?php
namespace App\Http\Controllers\Public\Business\Admin\Settings\Business\Notifications;
use App\Http\Controllers\Controller;
use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationPolicy,NotificationChannels,MobilePushChannel,TwilioNotificationProvider,NotificationAutomation,NotificationHealth,OwnerReportDigest,NotificationDeliveryQueue};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class NotificationManagementController extends Controller
{
    private function context(Request $r,bool $owner=true): array
    {
        $b=$r->attributes->get('current_business');$u=$r->user('business_admin');
        abort_unless($b instanceof Business&&$u instanceof BusinessUser&&(int)$u->business_id===(int)$b->id&&$b->is_active&&$b->approval_status==='Approved'&&$u->is_active&&$u->approval_status==='Approved'&&(!$owner||($u->isOwnerOf($b)&&(int)$u->role?->business_id===(int)$b->id&&$u->role?->is_active&&$u->role?->approval_status==='Approved')),403);
        abort_unless(NotificationPolicy::ready(),503,'Run notification phase 5 migration.');return [$b,$u];
    }
    public function index(Request $r)
    {
        [$business,$user]=$this->context($r);$catalog=NotificationPolicy::catalog();
        $filters=$r->validate(['module'=>'nullable|string|max:60','menu'=>'nullable|string|max:60','child'=>'nullable|string|max:60','event'=>'nullable|in:'.implode(',',array_keys($catalog)),'channel'=>'nullable|in:'.implode(',',NotificationPolicy::CHANNELS),'status'=>'nullable|in:queued,processing,accepted,skipped,expired,uncertain,failed','provider_status'=>'nullable|in:accepted,scheduled,queued,sending,sent,delivered,read,failed,undelivered,canceled']);
        $automationReady=NotificationAutomation::ready();$automation=$automationReady?DB::table(NotificationAutomation::TABLE)->where('business_id',$business->id)->first():null;$automation=(object)array_replace(NotificationAutomation::defaults(),(array)$automation);
        $health=$automationReady?NotificationHealth::read():[];$providerMonitoring=(bool)config('business_notifications.phone.status_monitor_enabled');
        $rows=DB::table('business_notification_rules')->where('business_id',$business->id)->get()->keyBy('event_type');
        $rules=[];foreach($catalog as $key=>$d)$rules[$key]=NotificationPolicy::resolve($key,$rows->get($key));
        $event=$filters['event']??null;
        $modules=array_values(array_unique(array_column($catalog,'module')));sort($modules);
        $filtered=array_filter($catalog,fn($d)=>(empty($filters['module'])||$d['module']===$filters['module'])&&(empty($filters['menu'])||$d['menu']===$filters['menu'])&&(empty($filters['child'])||$d['child']===$filters['child']));
        $menus=array_values(array_unique(array_column(array_filter($catalog,fn($d)=>empty($filters['module'])||$d['module']===$filters['module']),'menu')));sort($menus);
        $children=array_values(array_unique(array_filter(array_column(array_filter($catalog,fn($d)=>(empty($filters['module'])||$d['module']===$filters['module'])&&(empty($filters['menu'])||$d['menu']===$filters['menu'])),'child'))));sort($children);
        $q=DB::table('business_notification_deliveries')->where('business_id',$business->id)->where('created_at','>=',now()->subDays(30));
        $stats=(clone $q)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');
        $columns=['id','notification_id','channel','status','attempts','failure_code','priority','created_at','updated_at','accepted_at'];if($automationReady)$columns=array_merge($columns,['provider_status','provider_error_code','provider_checked_at','retired_at']);
        $queueHealth=app(NotificationDeliveryQueue::class)->counts((int)$business->id);
        $oldestQueued=DB::table('business_notification_deliveries')->where('business_id',$business->id)->where('status','queued')->where('available_at','<=',now())->min('created_at');
        $providerStats=$automationReady?(clone $q)->whereNotNull('provider_status')->selectRaw('provider_status, COUNT(*) AS total')->groupBy('provider_status')->pluck('total','provider_status'):collect();
        $logs=$q->when($automationReady&&!empty($filters['provider_status']),fn($q)=>$q->where('provider_status',$filters['provider_status']))->when(!empty($filters['channel']),fn($q)=>$q->where('channel',$filters['channel']))->when(!empty($filters['status']),fn($q)=>$q->where('status',$filters['status']))->orderByDesc('id')->paginate(25,$columns,'delivery_page')->withQueryString();
        $provider=['pusher'=>NotificationChannels::pusherReady(),'web_push'=>NotificationChannels::pushReady(),'mobile_push'=>MobilePushChannel::configured(),'email'=>(bool)config('business_notifications.email.enabled'),'whatsapp'=>TwilioNotificationProvider::configured('whatsapp'),'sms'=>TwilioNotificationProvider::configured('sms')];
        $members=$event&&!$catalog[$event]['approval']?BusinessUser::where('business_id',$business->id)->where('is_active',true)->where('approval_status','Approved')->orderBy('id')->get():collect();
        return view('public.business.admin.settings.business.notifications.management',compact('members','business','user','catalog','rules','event','modules','menus','children','filtered','stats','logs','provider','filters','automationReady','automation','health','providerMonitoring','oldestQueued','providerStats','queueHealth'));
    }
    public function save(Request $r)
    {
        [$b,$u]=$this->context($r);$catalog=NotificationPolicy::catalog();
        $v=$r->validate(['event'=>['required',Rule::in(array_keys($catalog))],'reset'=>'nullable|boolean','enabled'=>'nullable|boolean','recipient_mode'=>'nullable|in:default,owner,selected','recipient_user_ids'=>'nullable|array|max:200','recipient_user_ids.*'=>'integer|min:1|distinct','channels'=>'nullable|array|max:6','channels.*'=>['distinct',Rule::in(NotificationPolicy::CHANNELS)],'priority'=>'nullable|integer|min:0|max:2','title'=>'nullable|string|max:100','title_bn'=>'nullable|string|max:100','message'=>'nullable|string|max:180','message_bn'=>'nullable|string|max:180']);
        $event=$v['event'];$d=$catalog[$event];
        if(!empty($v['reset'])){DB::table('business_notification_rules')->where('business_id',$b->id)->where('event_type',$event)->delete();}
        else{
            $channels=$v['channels']??[];
            abort_if(array_diff($channels,NotificationPolicy::allowedChannels($event)),422,'Channel not permitted for this event.');
            foreach(['message','message_bn'] as $field)if(!empty($v[$field])&&!str_contains($v[$field],'{message}'))throw \Illuminate\Validation\ValidationException::withMessages([$field=>t('Keep {message} in the template.','টেমপ্লেটে {message} রাখুন।')]);
            $mode=$d['approval']?'default':(isset(OwnerReportDigest::DEFINITIONS[$event])?'owner':($v['recipient_mode']??'default'));
            $selected=$mode==='selected'?array_map('intval',$v['recipient_user_ids']??[]):[];
            if($mode==='selected'&&(!$selected||BusinessUser::where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->whereIn('id',$selected)->count()!==count($selected)))throw \Illuminate\Validation\ValidationException::withMessages(['recipient_user_ids'=>t('Choose active users from this business.','এই বিজনেসের সক্রিয় ব্যবহারকারী নির্বাচন করুন।')]);
            $values=['recipient_user_ids'=>json_encode($selected,JSON_THROW_ON_ERROR),'enabled'=>$d['approval']?true:(bool)($v['enabled']??false),'recipient_mode'=>$mode,'channels'=>json_encode(array_values($channels),JSON_THROW_ON_ERROR),'priority'=>$v['priority']??$d['priority'],'title'=>$v['title']??null,'title_bn'=>$v['title_bn']??null,'message'=>$v['message']??null,'message_bn'=>$v['message_bn']??null,'updated_by'=>$u->id,'updated_at'=>now()];
            DB::table('business_notification_rules')->upsert([['business_id'=>$b->id,'event_type'=>$event,'created_at'=>now()]+$values],['business_id','event_type'],array_keys($values));
        }
        return redirect()->route('business.admin.settings.business.notifications.management',['business'=>$b->domain,'event'=>$event])->with('success',t('Notification rule saved.','নোটিফিকেশন নিয়ম সংরক্ষিত হয়েছে।'));
    }
    public function automation(Request $r)
    {
        [$b,$u]=$this->context($r);abort_unless(NotificationAutomation::ready(),503,'Run notification phase 6 migration.');
        $v=$r->validate(['daily'=>'nullable|boolean','weekly'=>'nullable|boolean','reminder'=>'nullable|boolean','sales_report'=>'nullable|boolean','stock_report'=>'nullable|boolean','finance_report'=>'nullable|boolean','timezone'=>['required','string','max:64',Rule::in(\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC))],'run_time'=>'required|date_format:H:i','weekday'=>'required|integer|min:1|max:7','min_age_hours'=>'required|integer|min:1|max:168','retention_days'=>'required|in:0,30,60,90,180,365']);
        $values=['daily'=>(bool)($v['daily']??false),'weekly'=>(bool)($v['weekly']??false),'reminder'=>(bool)($v['reminder']??false),'sales_report'=>(bool)($v['sales_report']??false),'stock_report'=>(bool)($v['stock_report']??false),'finance_report'=>(bool)($v['finance_report']??false),'timezone'=>$v['timezone'],'run_time'=>$v['run_time'],'weekday'=>(int)$v['weekday'],'min_age_hours'=>(int)$v['min_age_hours'],'retention_days'=>(int)$v['retention_days'],'revision'=>(string)\Illuminate\Support\Str::uuid(),'updated_by'=>$u->id,'updated_at'=>now()];
        DB::table(NotificationAutomation::TABLE)->upsert([['business_id'=>$b->id,'created_at'=>now()]+$values],['business_id'],array_keys($values));
        return redirect()->route('business.admin.settings.business.notifications.management',['business'=>$b->domain])->with('success',t('Automation settings saved.','অটোমেশন সেটিংস সংরক্ষিত।'));
    }
    public function mute(Request $r)
    {
        [$b,$u]=$this->context($r,false);$v=$r->validate(['event'=>['required',Rule::in(array_keys(NotificationPolicy::catalog()))],'muted'=>'required|boolean']);
        $keys=['business_id'=>$b->id,'business_user_id'=>$u->id,'event_type'=>$v['event']];
        if($v['muted'])DB::table('business_notification_event_mutes')->insertOrIgnore($keys+['created_at'=>now(),'updated_at'=>now()]);
        else DB::table('business_notification_event_mutes')->where($keys)->delete();
        return back()->with('success',t('Personal alert preference saved.','ব্যক্তিগত সতর্কতার সেটিংস সংরক্ষিত।'));
    }
}
