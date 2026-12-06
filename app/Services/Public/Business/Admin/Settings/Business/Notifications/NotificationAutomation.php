<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use App\Models\{Business,BusinessUser};
use Illuminate\Support\Facades\{DB,Schema};
use Carbon\CarbonImmutable;
final class NotificationAutomation
{
    public const TABLE='business_notification_automation';
    public const EVENTS=['daily'=>'automation.daily-summary','weekly'=>'automation.weekly-summary','reminder'=>'automation.approval-reminder']+OwnerReportDigest::EVENTS;
    public static function ready(): bool {return Schema::hasTable(self::TABLE)&&Schema::hasTable('business_notification_health')&&Schema::hasColumn('business_notification_deliveries','provider_next_check_at')&&Schema::hasColumn(self::TABLE,'finance_report');}
    public static function defaults(): array {return ['daily'=>false,'weekly'=>false,'reminder'=>false,'sales_report'=>false,'stock_report'=>false,'finance_report'=>false,'timezone'=>'Asia/Dhaka','run_time'=>'09:00','weekday'=>1,'min_age_hours'=>24,'retention_days'=>0];}
    public static function schedule(object $s,string $kind,CarbonImmutable $clock): ?array
    {
        if(!isset(self::EVENTS[$kind])||!$s->{$kind})return null;
        $local=$clock->setTimezone($s->timezone);$today=$local->toDateString();$last='last_'.$kind;
        if(($s->{$last}??null)===$today||($kind==='weekly'&&$local->isoWeekday()!==(int)$s->weekday))return null;
        [$hour,$min]=array_map('intval',explode(':',$s->run_time));$due=$local->setTime($hour,$min);
        // Only today's due occurrence. Never replay missed calendar days. Settings take effect on a future due occurrence.
        if($clock->lt($due)||$due->lt(CarbonImmutable::parse($s->updated_at,config('app.timezone'))))return null;
        $end=$local->startOfDay();$start=$kind==='weekly'?$end->subDays(7):$end->subDay();
        return ['day'=>$today,'start'=>$start->setTimezone(config('app.timezone')),'end'=>$end->setTimezone(config('app.timezone'))];
    }
    public function pending(NotificationService $service,Business $b,BusinessUser $u,int $hours): int
    {
        return $service->approvalScope($b,$u)->where('approval_status','Pending')->where('current_assignee_id',$u->id)->where('updated_at','<=',now()->subHours($hours))->count();
    }
    public function run(NotificationService $service): int
    {
        if(!self::ready()||!$service->ready()||!NotificationPolicy::ready())throw new \RuntimeException('Notification automation migrations required');
        $clock=CarbonImmutable::now();$runs=0;$failed=false;
        DB::table(self::TABLE)->where(fn($q)=>$q->where('daily',true)->orWhere('weekly',true)->orWhere('reminder',true)->orWhere('sales_report',true)->orWhere('stock_report',true)->orWhere('finance_report',true))->orderBy('id')->chunkById(50,function($settings)use($service,$clock,&$runs,&$failed){
            foreach($settings as $s){
                if(app()->isDownForMaintenance())return false;
                try{
                    $b=Business::where('is_active',true)->where('approval_status','Approved')->find($s->business_id);if(!$b)continue;
                    foreach(self::EVENTS as $kind=>$event){
                        $period=self::schedule($s,$kind,$clock);if(!$period)continue;
                        $rule=app(NotificationPolicy::class)->rule($b,$event);
                        if($rule['enabled'])BusinessUser::where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->when(isset(OwnerReportDigest::DEFINITIONS[$event]),fn($q)=>$q->where('user_id',$b->owner_id))->orderBy('id')->chunkById(100,function($users)use($b,$s,$kind,$event,$period,$service){
                            foreach($users as $u){
                                if(app()->isDownForMaintenance())throw new \RuntimeException('maintenance');
                                DB::transaction(function()use($b,$u,$s,$kind,$event,$period,$service){
                                    $fresh=DB::table(self::TABLE)->where('business_id',$b->id)->lockForUpdate()->first();
                                    if(!$fresh||$fresh->revision!==$s->revision||!$fresh->{$kind}||($fresh->{'last_'.$kind}??null)===$period['day'])return;
                                    $active=BusinessUser::where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->find($u->id);if(!$active)return;
                                    $rule=app(NotificationPolicy::class)->rule($b,$event);if(!$rule['enabled']||!NotificationPolicy::recipientPermitted($b,$active,$rule))return;
                                    $key=$event.':'.$period['day'];
                                    if(DB::table('notifications')->where('business_id',$b->id)->where('notifiable_type',$active->getMorphClass())->where('notifiable_id',$active->id)->where('event_key',hash('sha256',$key))->exists())return;
                                    $payload=$this->payload($service,$b,$active,$s,$kind,$event,$period);if(!$payload)return;
                                    $service->publishAutomation($b,$active,$key,NotificationPolicy::applyTemplate($payload,$rule));
                                },3);
                            }
                        });
                        DB::table(self::TABLE)->where('business_id',$b->id)->where('revision',$s->revision)->update(['last_'.$kind=>$period['day']]);$runs++;
                    }
                }catch(\Throwable $e){$failed=true;logger()->warning('Notification automation run failed.',['business_id'=>(int)$s->business_id]);}
            }
        });
        if($failed)throw new \RuntimeException('One or more business automation runs failed.');return $runs;
    }
    private function payload(NotificationService $service,Business $b,BusinessUser $u,object $s,string $kind,string $event,array $period): ?array
    {
        if(isset(OwnerReportDigest::DEFINITIONS[$event]))return OwnerReportDigest::payload($b,$u,$event,$period,$s);
        $d=NotificationPolicy::catalog()[$event];
        if($kind==='reminder'){
            $count=$this->pending($service,$b,$u,(int)$s->min_age_hours);if(!$count)return null;
            $message='You have pending approval tasks requiring review.';$bn='আপনার পর্যালোচনার জন্য অনুমোদন বাকি আছে।';$url='/approval/pending-approvals?tab=inbox';
        }else{
            $q=$service->visible($b,$u)->where('notifications.business_id',$b->id)->whereIn('category',['approval','alert','operation'])->where('created_at','>=',$period['start'])->where('created_at','<',$period['end']);
            $count=(clone $q)->count();if(!$count)return null;
            $unread=(clone $q)->whereNull('read_at')->count();
            $from=$period['start']->setTimezone($s->timezone)->toDateString();$to=$period['end']->setTimezone($s->timezone)->subDay()->toDateString();
            $message="$from – $to: $count notifications ($unread unread at summary time).";$bn="$from – $to: $count টি নোটিফিকেশন (সারসংক্ষেপের সময় $unread টি অপঠিত)।";$url='/settings/business/notifications';
        }
        return ['title'=>$d['title'],'title_bn'=>$d['title_bn'],'message'=>$message,'message_bn'=>$bn,'module'=>$kind==='reminder'?'approval':'settings','event'=>$event,'url'=>$url,'automation_day'=>$period['day']];
    }
    public function current(NotificationService $service,Business $b,BusinessUser $u,object $notice): bool
    {
        if(!self::ready())return false;$data=(array)$notice->data;$kind=array_search($data['event']??'',self::EVENTS,true);if($kind===false)return false;
        $s=DB::table(self::TABLE)->where('business_id',$b->id)->first();if(!$s||!$s->{$kind})return false;
        if(($data['automation_day']??null)!==now($s->timezone)->toDateString())return false;
        // Old pending reminders must not be delivered after approval or permission revocation.
        if(isset(OwnerReportDigest::DEFINITIONS[$data['event']]))return OwnerReportDigest::permitted($b,$u,$data['event']);
        return $kind!=='reminder'||$this->pending($service,$b,$u,(int)$s->min_age_hours)>0;
    }
}
