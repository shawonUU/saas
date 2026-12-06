<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use App\Models\{Business,BusinessUser};
use Illuminate\Support\Facades\{DB,Schema};
final class NotificationPolicy
{
    public const CHANNELS=['pusher','web_push','mobile_push','email','whatsapp','sms'];
    private const APPROVAL=[
        'assigned'=>['Approval required','অনুমোদন প্রয়োজন'], 'overdue'=>['Approval overdue','অনুমোদনের সময় শেষ'],
        'escalated'=>['Approval escalation','অনুমোদন সতর্কতা'], 'approved'=>['Approval completed','অনুমোদন সম্পন্ন'],
        'rejected'=>['Approval rejected','আবেদন প্রত্যাখ্যাত'], 'cancelled'=>['Approval cancelled','আবেদন বাতিল'],
        'reassigned'=>['Approval reassigned','অনুমোদনের দায়িত্ব পরিবর্তন']
    ];
    public static function ready(): bool {return Schema::hasTable('business_notification_rules')&&Schema::hasTable('business_notification_event_mutes')&&Schema::hasColumn('business_notification_deliveries','priority');}
    public static function catalog(): array
    {
        $out=[];
        foreach(self::APPROVAL as $key=>$label)$out['approval.'.$key]=['module'=>'approval','menu'=>'pending-approvals','child'=>null,'title'=>$label[0],'title_bn'=>$label[1],'approval'=>true,'owner_only'=>false,'external'=>true,'priority'=>in_array($key,['overdue','escalated'],true)?2:1];
        foreach(OperationalEventRegistry::EVENTS as $key=>$d)$out[$key]=['module'=>$d[0],'menu'=>$d[1],'child'=>$d[2],'title'=>$d[4],'title_bn'=>$d[5],'approval'=>false,'owner_only'=>$d[7],'external'=>$d[6],'priority'=>str_ends_with($key,'.overdue')?2:($d[6]?1:0)];
        foreach(['automation.daily-summary'=>['Daily notification summary','দৈনিক নোটিফিকেশন সারসংক্ষেপ'],'automation.weekly-summary'=>['Weekly notification summary','সাপ্তাহিক নোটিফিকেশন সারসংক্ষেপ'],'automation.approval-reminder'=>['Pending approval reminder','অপেক্ষমাণ অনুমোদনের রিমাইন্ডার']] as $key=>$label)$out[$key]=['module'=>'settings','menu'=>'business','child'=>'notifications','title'=>$label[0],'title_bn'=>$label[1],'approval'=>false,'owner_only'=>false,'external'=>false,'priority'=>$key==='automation.approval-reminder'?1:0];
        foreach(OwnerReportDigest::DEFINITIONS as $event=>$d)$out[$event]=['module'=>$d[0],'menu'=>$d[1],'child'=>$d[2],'title'=>$d[3],'title_bn'=>$d[4],'approval'=>false,'owner_only'=>true,'external'=>false,'priority'=>0];
        return $out;
    }
    public static function allowedChannels(string $event): array
    {if(isset(OwnerReportDigest::DEFINITIONS[$event]))return ['pusher'];return array_values(array_filter(self::CHANNELS,fn($c)=>!in_array($c,PhoneNotificationContacts::CHANNELS,true)||PhoneNotificationContacts::allowed($c,$event)));}
    public static function defaults(string $event): array
    {
        $d=self::catalog()[$event]??null;
        $channels=$d?($d['external']?self::allowedChannels($event):['pusher']):['pusher'];
        return ['enabled'=>true,'recipient_mode'=>'default','recipient_user_ids'=>[],'channels'=>$channels,'priority'=>$d['priority']??0,'title'=>null,'title_bn'=>null,'message'=>null,'message_bn'=>null];
    }
    public function rule(Business $b,string $event): array
    {
        $default=self::defaults($event);
        if(!self::ready()||!isset(self::catalog()[$event]))return $default;
        return self::resolve($event,DB::table('business_notification_rules')->where('business_id',$b->id)->where('event_type',$event)->first());
    }
    public static function resolve(string $event,?object $row): array
    {
        $default=self::defaults($event);$d=self::catalog()[$event]??null;
        if(!$row||!$d)return $default;
        $channels=json_decode((string)$row->channels,true);
        return ['enabled'=>$d['approval']?true:(bool)$row->enabled,'recipient_mode'=>$d['approval']?'default':(in_array($row->recipient_mode,['owner','selected'],true)?$row->recipient_mode:'default'),'recipient_user_ids'=>array_map('intval',(array)json_decode((string)($row->recipient_user_ids??'[]'),true)),'channels'=>is_array($channels)?array_values(array_intersect(self::allowedChannels($event),$channels)):[],'priority'=>max(0,min(2,(int)$row->priority)),'title'=>$row->title,'title_bn'=>$row->title_bn,'message'=>$row->message,'message_bn'=>$row->message_bn];
    }
    public function muted(Business $b,BusinessUser $u,string $event): bool
    {return self::ready()&&DB::table('business_notification_event_mutes')->where('business_id',$b->id)->where('business_user_id',$u->id)->where('event_type',$event)->exists();}
    public static function applyTemplate(array $payload,array $rule): array
    {
        foreach(['title','title_bn','message','message_bn'] as $key){
            if(!empty($rule[$key]))$payload[$key]=str_starts_with($key,'message')?str_replace('{message}',(string)($payload[$key]??''),$rule[$key]):$rule[$key];
        }
        $payload['priority']=$rule['priority'];return $payload;
    }
    public static function recipientPermitted(Business $b,BusinessUser $u,array $rule): bool
    {return match($rule['recipient_mode']){'owner'=>$u->isOwnerOf($b),'selected'=>in_array((int)$u->id,$rule['recipient_user_ids'],true),default=>true};}
    public function permits(Business $b,BusinessUser $u,array $data,string $channel): bool
    {
        if(!\App\Services\Authority\Admin\PlatformSettings\Notifications\ChannelAccess\AuthorityChannelPolicy::allows((int)$b->id,$channel))return false;
        $event=(string)($data['event']??'');
        if(str_starts_with($event,'platform.'))return $channel==='pusher'&&$u->isOwnerOf($b)&&(int)$u->role?->business_id===(int)$b->id&&$u->role?->is_active&&$u->role?->approval_status==='Approved';
        if(isset(OwnerReportDigest::DEFINITIONS[$event])&&($channel!=='pusher'||!OwnerReportDigest::permitted($b,$u,$event)))return false;
        // Retain delivery compatibility for legacy approval event types not in the configurable catalog.
        if(!isset(self::catalog()[$event]))return true;
        $rule=$this->rule($b,$event);
        return $rule['enabled']&&self::recipientPermitted($b,$u,$rule)&&in_array($channel,$rule['channels'],true)&&($channel==='pusher'||!$this->muted($b,$u,$event));
    }
}
