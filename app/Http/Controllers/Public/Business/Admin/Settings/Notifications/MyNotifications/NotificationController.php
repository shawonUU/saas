<?php
namespace App\Http\Controllers\Public\Business\Admin\Settings\Notifications\MyNotifications;

use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Settings\Notifications\{NotificationService,NotificationChannels,MobilePushDevices,MobilePushChannel,PhoneNotificationContacts,TwilioNotificationProvider,NotificationPolicy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,DB,Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    private function context(Request $request, bool $requiresSettings = false): array
    {
        $business = $request->attributes->get('current_business');
        $user = $request->user('business_admin');
        abort_unless($business instanceof Business && $user instanceof BusinessUser
            && NotificationService::eligibleUser($business, $user), 403);

        // Opening settings or enabling a channel uses the leaf permission. Bell reads and opt-outs are personal.
        if ($requiresSettings) {
            app(Access::class)->check($request, 'settings', 'notifications', 'my-notifications');
        }
        return [$business, $user];
    }
    private function safeUrl(Request $request,mixed $url): ?string
    {
        if(!is_string($url)||strlen($url)>2048||preg_match('/[\x00-\x20\\\\]/',$url))return null;
        // Only local paths and same-origin URLs; do not allow protocol-relative or encoded slash redirects.
        if(str_starts_with($url,'/')&&!str_starts_with($url,'//')&&!preg_match('~^/(%2f|%5c)~i',$url))return $url;
        $p=parse_url($url);if(!$p||isset($p['user'])||isset($p['pass']))return null;
        if(strtolower($p['host']??'')!==strtolower($request->getHost())||($p['scheme']??'')!==$request->getScheme()||($p['port']??(($p['scheme']??'')==='https'?443:80))!==$request->getPort())return null;
        return $url;
    }
    private function item(Request $request,$notice): array
    {
        $data=(array)$notice->data;$bn=session('portal_lang')==='bn';
        return ['id'=>$notice->id,'title'=>Str::limit((string)($data[$bn?'title_bn':'title']??$data['title']??t('Notification','নোটিফিকেশন')),110),'message'=>Str::limit((string)($data[$bn?'message_bn':'message']??$data['message']??$data['body']??''),250),'module'=>Str::limit((string)($data['module']??'system'),25),'time'=>$notice->created_at?->diffForHumans()??'','priority'=>max(0,min(2,(int)($data['priority']??0))),'unread'=>$notice->read_at===null,'url'=>$this->safeUrl($request,$data['url']??$data['action_url']??null),'read_url'=>route('business.admin.settings.notifications.my-notifications.read',['business'=>$request->route('business'),'notification'=>$notice->id])];
    }
    public function latest(Request $request,NotificationService $service)
    {
        [$b,$u]=$this->context($request);
        if(!Schema::hasTable('notifications'))return response()->json(['items'=>[],'unread'=>0,'setup_required'=>true]);
        // Without the worker, recent committed events still become visible on the next refresh; no provider IO here.
        $service->importPending($b,$u,12);$service->syncReadHistory($b,$u);
        $q=$service->visible($b,$u);
        return response()->json(['items'=>(clone $q)->latest()->orderByDesc('id')->limit(12)->get()->map(fn($n)=>$this->item($request,$n))->values(),'unread'=>(clone $q)->whereNull('read_at')->count()]);
    }
    public function index(Request $request,NotificationService $service)
    {
        [$business,$user]=$this->context($request, true);
        if ($request->routeIs('business.admin.settings.business.notifications.index')) {
            return redirect()->route('business.admin.settings.notifications.my-notifications.index', ['business' => $business->domain] + $request->query());
        }
        abort_unless($service->ready(),503,'Run the notification migration first.');
        $service->importPending($business,$user,50);$service->syncReadHistory($business,$user);
        $filter=$request->validate(['status'=>'nullable|in:all,unread','category'=>'nullable|in:all,approval,operation,alert,automation,platform,reports']);
        $q=$service->visible($business,$user);$unread=(clone $q)->whereNull('read_at')->count();
        if(($filter['status']??'all')==='unread')$q->whereNull('read_at');
        if(($filter['category']??'all')==='reports')$q->whereIn('category',['owner-report-sales','owner-report-stock','owner-report-finance']);elseif(($filter['category']??'all')!=='all')$q->where('category',$filter['category']);
        $records=$q->latest()->orderByDesc('id')->paginate(20)->withQueryString();$items=$records->getCollection()->map(fn($n)=>$this->item($request,$n));
        $prefs=DB::table('business_notification_preferences')->where('business_id',$business->id)->where('business_user_id',$user->id)->first();
        $deviceCount=DB::table('business_push_subscriptions')->where('business_id',$business->id)->where('business_user_id',$user->id)->whereNull('revoked_at')->where('expires_at','>',now())->count();
        $mobileDeviceCount=MobilePushDevices::ready()?MobilePushDevices::active($business,$user)->count():0;
        $mobileReady=MobilePushDevices::ready()&&MobilePushChannel::configured();
        $phoneState=app(PhoneNotificationContacts::class)->state($business,$user,$request->session()->getId());
        $phoneVerifyReady=$phoneState['ready']&&TwilioNotificationProvider::verifyReady();$phoneChannelReady=['whatsapp'=>TwilioNotificationProvider::configured('whatsapp'),'sms'=>TwilioNotificationProvider::configured('sms')];
        $managementReady=NotificationPolicy::ready();
        $eventCatalog=$managementReady?NotificationPolicy::catalog():[];
        $eventMutes=$managementReady?DB::table('business_notification_event_mutes')->where('business_id',$business->id)->where('business_user_id',$user->id)->pluck('event_type')->all():[];
        return view('public.business.admin.settings.notifications.my-notifications.index',compact('managementReady','eventCatalog','eventMutes','business','records','items','unread','prefs','deviceCount','user','mobileDeviceCount','mobileReady','phoneState','phoneVerifyReady','phoneChannelReady'));
    }
    public function read(Request $request,string $business,string $notification,NotificationService $service)
    {
        [$b,$u]=$this->context($request);abort_unless(Schema::hasTable('notifications'),404);$service->read($b,$u,$notification);
        return $request->expectsJson()?response()->json(['ok'=>true]):back();
    }
    public function readAll(Request $request,NotificationService $service)
    {
        [$b,$u]=$this->context($request);abort_unless(Schema::hasTable('notifications'),404);$service->read($b,$u);
        return $request->expectsJson()?response()->json(['ok'=>true]):back();
    }
    public function preferences(Request $request,NotificationService $service)
    {
        [$b,$u]=$this->context($request, $request->boolean('email'));abort_unless($service->ready(),503);$v=$request->validate(['email'=>'required|boolean']);
        abort_if($v['email']&&(!config('business_notifications.email.enabled')||!$u->email_verified_at),422,'Verified email and configured mail transport are required.');
        DB::table('business_notification_preferences')->upsert([['business_id'=>$b->id,'business_user_id'=>$u->id,'email'=>(bool)$v['email'],'created_at'=>now(),'updated_at'=>now()]],['business_id','business_user_id'],['email','updated_at']);
        return back()->with('success',t('Notification preference saved.','নোটিফিকেশন সেটিংস সংরক্ষিত।'));
    }
    private function phoneContext(Request $request, bool $requiresSettings = false): array
    {
        [$b,$u]=$this->context($request, $requiresSettings);abort_unless(PhoneNotificationContacts::ready(),503);abort_unless($request->isSecure(),422,'HTTPS required.');return [$b,$u];
    }
    public function phoneStart(Request $request,PhoneNotificationContacts $contacts,TwilioNotificationProvider $provider)
    {
        [$b,$u]=$this->phoneContext($request, true);$raw=$request->input('phone');$number=is_string($raw)&&strlen($raw)<=40?TwilioNotificationProvider::normalize($raw):'';
        if($request->input('consent')!=='1'||!TwilioNotificationProvider::validPhone($number))return back()->with('phone_error',t('Enter an allowed mobile number and consent to the verification SMS.','অনুমোদিত মোবাইল নম্বর লিখুন এবং যাচাই SMS পাঠানোর সম্মতি দিন।'));
        if(!$contacts->start($b,$u,$request->session()->getId(),$number,$provider))return back()->with('phone_error',t('Verification could not be started. Check setup, wait two minutes, or try another day if your limit is reached.','যাচাই শুরু হয়নি। সেটআপ দেখুন, দুই মিনিট অপেক্ষা করুন অথবা দৈনিক সীমা শেষ হলে অন্যদিন চেষ্টা করুন।'));
        return back()->with('phone_success',t('Verification requested. Enter the code sent to your phone.','যাচাই অনুরোধ করা হয়েছে। ফোনে আসা কোড লিখুন।'));
    }
    public function phoneCheck(Request $request,PhoneNotificationContacts $contacts,TwilioNotificationProvider $provider)
    {
        [$b,$u]=$this->phoneContext($request, true);$code=$request->input('code');
        if(!is_string($code)||!$contacts->verify($b,$u,$request->session()->getId(),$code,$provider))return back()->with('phone_error',t('Verification failed or expired. Check the code or request a new one.','যাচাই ব্যর্থ বা মেয়াদ শেষ। কোড দেখুন অথবা নতুন কোড নিন।'));
        return back()->with('phone_success',t('Phone verified. Choose each alert channel separately.','ফোন যাচাই হয়েছে। প্রতিটি নোটিফিকেশন চ্যানেল আলাদাভাবে চালু করুন।'));
    }
    public function phoneConsent(Request $request,PhoneNotificationContacts $contacts)
    {
        [$b,$u]=$this->phoneContext($request, $request->input('action') === 'enable');$channel=$request->input('channel');$action=$request->input('action');
        abort_unless(is_string($channel)&&in_array($channel,PhoneNotificationContacts::CHANNELS,true)&&in_array($action,['enable','disable'],true),422);
        if($action==='enable'&&$request->input('consent')!=='1')return back()->with('phone_error',t('Explicit consent is required.','স্পষ্ট সম্মতি প্রয়োজন।'));
        if(!$contacts->consent($b,$u,$channel,$action==='enable'))return back()->with('phone_error',t('Verify your phone and check provider setup first.','আগে ফোন যাচাই এবং প্রোভাইডার সেটআপ পরীক্ষা করুন।'));
        return back()->with('phone_success',t('Alert preference saved.','নোটিফিকেশন সেটিংস সংরক্ষিত।'));
    }
    public function phoneForget(Request $request,PhoneNotificationContacts $contacts)
    {
        [$b,$u]=$this->phoneContext($request);$contacts->forget($b,$u);return back()->with('phone_success',t('Phone removed and both message channels disabled.','ফোন মুছে ফেলা হয়েছে এবং দুই মেসেজ চ্যানেল বন্ধ।'));
    }
    public function pusherAuth(Request $request,NotificationService $service)
    {
        [$b,$u]=$this->context($request);abort_unless($service->ready()&&NotificationChannels::pusherReady(),503);
        $v=$request->validate(['socket_id'=>'required|regex:/^\d+\.\d+$/D|max:64','channel_name'=>'required|string|max:180']);
        abort_unless(hash_equals(NotificationChannels::channel($b,$u),$v['channel_name']),403);
        return response()->json(json_decode(NotificationChannels::pusher()->authorizeChannel($v['channel_name'],$v['socket_id']),true,512,JSON_THROW_ON_ERROR));
    }
    public function subscribe(Request $request,NotificationService $service)
    {
        [$b,$u]=$this->context($request, true);abort_unless($service->ready()&&NotificationChannels::pushReady(),503);abort_unless($request->isSecure(),422,'HTTPS is required.');
        $v=$request->validate(['endpoint'=>'required|string|max:2048','keys'=>'required|array:p256dh,auth','keys.p256dh'=>'required|string|regex:/^[A-Za-z0-9_-]{87}$/D','keys.auth'=>'required|string|regex:/^[A-Za-z0-9_-]{22}$/D']);
        abort_unless(NotificationChannels::allowedEndpoint($v['endpoint']),422,'Unsupported push endpoint.');
        $hash=hash('sha256',$v['endpoint']);$session=hash('sha256',$request->session()->getId());
        DB::transaction(function()use($b,$u,$v,$hash,$session){
            BusinessUser::where('business_id',$b->id)->whereKey($u->id)->lockForUpdate()->firstOrFail();
            $prior=DB::table('business_push_subscriptions')->where('endpoint_hash',$hash)->lockForUpdate()->first();
            // An endpoint previously used by another account may not be silently claimed; client must unsubscribe and create a new one.
            abort_if($prior&&((int)$prior->business_id!==(int)$b->id||(int)$prior->business_user_id!==(int)$u->id),409,'Unsubscribe this browser and enable notifications again.');
            
            $active=$prior&&!$prior->revoked_at&&\Illuminate\Support\Carbon::parse($prior->expires_at)->gt(now());
            abort_if(!$active&&DB::table('business_push_subscriptions')->where('business_id',$b->id)->where('business_user_id',$u->id)->whereNull('revoked_at')->where('expires_at','>',now())->count()>=10,422,'Browser device limit reached. Disable unused devices first.');
            $values=['business_id'=>$b->id,'business_user_id'=>$u->id,'session_hash'=>$session,'encrypted_subscription'=>Crypt::encryptString(json_encode($v,JSON_THROW_ON_ERROR)),'expires_at'=>now()->addMinutes((int)config('session.lifetime',120)),'revoked_at'=>null,'updated_at'=>now()];
            if($prior)DB::table('business_push_subscriptions')->where('id',$prior->id)->update($values);
            else {
                DB::table('business_push_subscriptions')->insertOrIgnore(['endpoint_hash'=>$hash,'created_at'=>now()]+$values);
                abort_unless(DB::table('business_push_subscriptions')->where('endpoint_hash',$hash)->where('business_id',$b->id)->where('business_user_id',$u->id)->exists(),409,'Unsubscribe this browser and enable notifications again.');
            }
            DB::table('business_notification_preferences')->upsert([['business_id'=>$b->id,'business_user_id'=>$u->id,'web_push'=>true,'created_at'=>now(),'updated_at'=>now()]],['business_id','business_user_id'],['web_push','updated_at']);
        },3);
        return response()->json(['ok'=>true]);
    }
    public function unsubscribe(Request $request,NotificationService $service)
    {
        [$b,$u]=$this->context($request);abort_unless($service->ready(),503);
        $v=$request->validate(['endpoint'=>'required|string|max:2048']);
        DB::table('business_push_subscriptions')->where('business_id',$b->id)->where('business_user_id',$u->id)->where('endpoint_hash',hash('sha256',$v['endpoint']))->update(['revoked_at'=>now(),'updated_at'=>now()]);
        return response()->json(['ok'=>true]);
    }
    public function mobileRegister(Request $request,MobilePushDevices $devices)
    {
        [$b,$u]=$this->context($request, true);abort_unless(MobilePushDevices::ready()&&MobilePushChannel::configured(),503);abort_unless($request->isSecure()&&$request->expectsJson(),422,'HTTPS and JSON required.');
        $v=$request->validate(['token'=>'required|string|max:4096','platform'=>'required|in:android,ios','consent'=>'required|accepted']);
        abort_unless(MobilePushDevices::validToken($v['token']),422,'Invalid FCM token.');
        $devices->register($b,$u,$request->session()->getId(),$v['platform'],$v['token']);return response()->json(['ok'=>true]);
    }
    public function mobileRefresh(Request $request,MobilePushDevices $devices)
    {
        [$b,$u]=$this->context($request);abort_unless(MobilePushDevices::ready()&&MobilePushChannel::configured(),503);abort_unless($request->isSecure()&&$request->expectsJson(),422,'HTTPS and JSON required.');
        $v=$request->validate(['token'=>'required|string|max:4096']);abort_unless(MobilePushDevices::validToken($v['token']),422,'Invalid FCM token.');
        return response()->json(['ok'=>$devices->refresh($b,$u,$request->session()->getId(),$v['token'])]);
    }
    public function mobileRevoke(Request $request,MobilePushDevices $devices)
    {
        [$b,$u]=$this->context($request);abort_unless(MobilePushDevices::ready(),503);abort_unless($request->isSecure()&&$request->expectsJson(),422,'HTTPS and JSON required.');
        $v=$request->validate(['token'=>'required|string|max:4096']);abort_unless(MobilePushDevices::validToken($v['token']),422,'Invalid FCM token.');
        $devices->revoke($b,$u,$request->session()->getId(),$v['token']);return response()->json(['ok'=>true]);
    }
    public function mobileRevokeAll(Request $request,MobilePushDevices $devices)
    {
        [$b,$u]=$this->context($request);abort_unless(MobilePushDevices::ready(),503);
        $devices->revokeAll($b,$u);return $request->expectsJson()?response()->json(['ok'=>true]):back()->with('success',t('Mobile notifications disabled on all devices.','সব ডিভাইসে মোবাইল নোটিফিকেশন বন্ধ করা হয়েছে।'));
    }
    public function pushRefresh(Request $request,NotificationService $service)
    {
        [$b,$u]=$this->context($request);abort_unless($service->ready()&&NotificationChannels::pushReady(),503);
        $v=$request->validate(['endpoint'=>'required|string|max:2048']);
        $count=DB::table('business_push_subscriptions')->where('business_id',$b->id)->where('business_user_id',$u->id)->where('endpoint_hash',hash('sha256',$v['endpoint']))->where('session_hash',hash('sha256',$request->session()->getId()))->whereNull('revoked_at')->where('expires_at','>',now())->update(['expires_at'=>now()->addMinutes((int)config('session.lifetime',120)),'updated_at'=>now()]);
        return response()->json(['ok'=>$count>0]);
    }

    public function mute(Request $request)
    {
        [$business, $user] = $this->context($request, ! $request->boolean('muted'));
        abort_unless(NotificationPolicy::ready(), 503, 'Run notification phase 5 migration.');
        $values = $request->validate([
            'event' => ['required', Rule::in(array_keys(NotificationPolicy::catalog()))],
            'muted' => 'required|boolean',
        ]);
        $keys = ['business_id' => $business->id, 'business_user_id' => $user->id, 'event_type' => $values['event']];
        if ($values['muted']) {
            DB::table('business_notification_event_mutes')->insertOrIgnore($keys + ['created_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table('business_notification_event_mutes')->where($keys)->delete();
        }

        return back()->with('success', t('Personal alert preference saved.', 'ব্যক্তিগত সতর্কতার সেটিংস সংরক্ষিত।'));
    }
}
