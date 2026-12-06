<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;

use App\Models\{Business,BusinessUser};
use Illuminate\Support\Facades\{Crypt,DB,Mail};

final class NotificationChannels
{
    private ?MobilePushChannel $mobile=null;
    public static function pusherReady(): bool
    {
        $c=config('business_notifications.pusher');
        return (bool)($c['enabled']??false)&&class_exists(\Pusher\Pusher::class)&&!empty($c['key'])&&!empty($c['secret'])&&ctype_digit((string)$c['app_id'])&&preg_match('/^[a-z0-9-]+$/D',(string)$c['cluster']);
    }
    public static function pushReady(): bool
    {
        $c=config('business_notifications.web_push');return (bool)($c['enabled']??false)&&class_exists(\Minishlink\WebPush\WebPush::class)&&!empty($c['public_key'])&&!empty($c['private_key'])&&!empty($c['subject']);
    }
    public static function pusher(): \Pusher\Pusher
    {
        if(!self::pusherReady())throw new \RuntimeException('pusher_unavailable');
        $c=config('business_notifications.pusher');return new \Pusher\Pusher($c['key'],$c['secret'],$c['app_id'],['cluster'=>$c['cluster'],'useTLS'=>true,'timeout'=>10]);
    }
    public static function channel(Business $b,BusinessUser $u): string {return 'private-business.'.(int)$b->id.'.user.'.(int)$u->id.'.notifications';}
    public static function allowedEndpoint(string $endpoint): bool
    {
        if(strlen($endpoint)>2048||preg_match('/[\x00-\x20\\\\]/',$endpoint))return false;
        $p=parse_url($endpoint);if(!$p||($p['scheme']??'')!=='https'||isset($p['user'],$p['pass'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||($p['port']??443)!==443||empty($p['path']))return false;
        $host=strtolower($p['host']??'');
        return in_array($host,['fcm.googleapis.com','updates.push.services.mozilla.com','web.push.apple.com'],true)||str_ends_with($host,'.push.apple.com')||str_ends_with($host,'.notify.windows.com');
    }
    public function send(object $delivery,Business $b,BusinessUser $u,object $notice): string
    {
        if(!NotificationService::eligibleUser($b,$u)||!app(NotificationPolicy::class)->permits($b,$u,(array)$notice->data,(string)$delivery->channel))return 'skipped';
        // Only opaque invalidation over WebSockets; no financial or document payload leaves the tenant application.
        if($delivery->channel==='pusher'){
            if(!self::pusherReady())return 'skipped';
            self::pusher()->trigger(self::channel($b,$u),'notifications.changed',['notification_id'=>$notice->id]);return 'accepted';
        }
        if($delivery->channel==='mobile_push')return ($this->mobile??=new MobilePushChannel())->send($delivery,$b,$u);
        if(in_array($delivery->channel,PhoneNotificationContacts::CHANNELS,true))return app(PhoneNotificationContacts::class)->send($delivery,$b,$u,$notice,app(TwilioNotificationProvider::class));
        $prefs=DB::table('business_notification_preferences')->where('business_id',$b->id)->where('business_user_id',$u->id)->first();
        if($delivery->channel==='email'){
            if(!config('business_notifications.email.enabled')||(!app()->environment('testing')&&in_array(config('mail.default'),['log','array'],true))||!$prefs?->email||!$u->email_verified_at||!filter_var($u->email,FILTER_VALIDATE_EMAIL))return 'skipped';
            // No approval amount, names or private documents are included in email or lock-screen payloads.
            Mail::raw('You have a new notification. Sign in to your business administration portal to review it. / আপনার নতুন নোটিফিকেশন আছে। অ্যাডমিন পোর্টালে লগইন করুন।',fn($m)=>$m->to($u->email)->subject('ERP notification'));return 'accepted';
        }
        if($delivery->channel!=='web_push'||!self::pushReady()||!$prefs?->web_push)return 'skipped';
        $sub=DB::table('business_push_subscriptions')->where('id',$delivery->target_id)->where('business_id',$b->id)->where('business_user_id',$u->id)->whereNull('revoked_at')->where('expires_at','>',now())->first();
        if(!$sub)return 'skipped';
        $data=json_decode(Crypt::decryptString($sub->encrypted_subscription),true,512,JSON_THROW_ON_ERROR);
        if(!self::allowedEndpoint($data['endpoint']??''))return 'skipped';
        $c=config('business_notifications.web_push');
        // web-push-php v11 uses a PSR-18 client. No redirects to untrusted endpoints.
        $client=new \GuzzleHttp\Client(['timeout'=>10,'connect_timeout'=>5,'allow_redirects'=>false]);
        $push=new \Minishlink\WebPush\WebPush(['VAPID'=>['subject'=>$c['subject'],'publicKey'=>$c['public_key'],'privateKey'=>$c['private_key']]],['TTL'=>900,'urgency'=>'normal'],$client);
        $report=$push->sendOneNotification(\Minishlink\WebPush\Subscription::create($data),json_encode(['id'=>$notice->id,'title'=>'ERP notification','body'=>'You have a new notification. Open your business portal.','url'=>'/settings/business/notifications'],JSON_THROW_ON_ERROR));
        if($report->isSubscriptionExpired()){DB::table('business_push_subscriptions')->where('id',$sub->id)->where('session_hash',$sub->session_hash)->update(['revoked_at'=>now(),'updated_at'=>now()]);return 'expired';}
        if(!$report->isSuccess())throw new \RuntimeException('web_push_provider_error');
        return 'accepted';
    }
}
