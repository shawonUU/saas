<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use Illuminate\Support\Facades\DB;
final class NotificationMaintenance
{
    public const TERMINAL=['accepted','skipped','expired','failed'];
    public function poll(TwilioNotificationProvider $provider): array
    {
        if(!NotificationAutomation::ready())throw new \RuntimeException('Phase 6 migration required.');
        if(!config('business_notifications.phone.status_monitor_enabled'))return ['checked'=>0,'errors'=>0];
        $checked=0;$errors=0;
        $jobs=DB::table('business_notification_deliveries')->whereIn('channel',['sms','whatsapp'])->where('status','accepted')->whereNull('retired_at')->whereNotNull('provider_sid')->where('provider_next_check_at','<=',now())->where('accepted_at','>=',now()->subDays(3))->orderBy('provider_next_check_at')->limit(20)->get(['id','provider_sid','provider_next_check_at','channel']);
        foreach($jobs as $j){
            if(app()->isDownForMaintenance())break;
            $q=DB::table('business_notification_deliveries')->where('id',$j->id)->where('provider_sid',$j->provider_sid)->whereNull('retired_at')->where('provider_next_check_at',$j->provider_next_check_at);
            $lease=now()->addMinutes(15)->format('Y-m-d H:i:s');if(!$q->update(['provider_next_check_at'=>$lease]))continue;
            try{$r=$provider->messageStatus($j->provider_sid);if(!$r)throw new \RuntimeException('provider_status_unavailable');
                DB::table('business_notification_deliveries')->where('id',$j->id)->where('provider_sid',$j->provider_sid)->whereNull('retired_at')->where('provider_next_check_at',$lease)->update(['provider_status'=>$r['status'],'provider_error_code'=>$r['error_code'],'provider_checked_at'=>now(),'provider_next_check_at'=>self::nextCheck($r['status'],$j->channel),'updated_at'=>now()]);$checked++;
            }catch(\Throwable $e){$errors++;}
        }
        // Polling errors keep the lease delay and previous provider result; never trigger a resend.
        return compact('checked','errors');
    }
    public static function nextCheck(string $status,string $channel): mixed
    {
        if(in_array($status,['read','failed','undelivered','canceled'],true)||($status==='delivered'&&$channel==='sms'))return null;
        return now()->addMinutes($status==='delivered'?60:15);
    }
    public function retire(): int
    {
        if(!NotificationAutomation::ready())throw new \RuntimeException('Phase 6 migration required.');$count=0;
        // Minimize transport metadata, keeping the unique delivery row and status for deduplication/history.
        DB::table(NotificationAutomation::TABLE)->whereBetween('retention_days',[30,365])->orderBy('id')->chunkById(50,function($settings)use(&$count){
            foreach($settings as $s){
                if(app()->isDownForMaintenance())return false;
                DB::transaction(function()use($s,&$count){
                    $fresh=DB::table(NotificationAutomation::TABLE)->where('id',$s->id)->lockForUpdate()->first();if(!$fresh||$fresh->revision!==$s->revision||(int)$fresh->retention_days<30)return;
                    $q=DB::table('business_notification_deliveries')->where('business_id',$s->business_id)->whereIn('status',self::TERMINAL)->whereNull('retired_at')->where('updated_at','<',now()->subDays((int)$fresh->retention_days));
                    $ids=(clone $q)->orderBy('id')->limit(1000)->pluck('id');if($ids->isEmpty())return;
                    $count+=$q->whereIn('id',$ids)->update(['provider_sid'=>null,'claim_token'=>null,'provider_next_check_at'=>null,'retired_at'=>now()]);
                },3);
            }
        });return $count;
    }
}
