<?php
namespace App\Console\Commands;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationService,NotificationChannels,OperationalNotificationScanner,NotificationAutomation,NotificationHealth,NotificationDeliveryQueue};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchBusinessNotifications extends Command
{
    protected $signature='notifications:dispatch {--watch : Keep processing committed notification events}';
    protected $description='Import committed approval notifications and deliver configured channels without changing business transactions';
    public function handle(NotificationService $service,NotificationChannels $channels,NotificationDeliveryQueue $queue): int
    {
        if(!$service->ready()||!NotificationAutomation::ready()||!\App\Services\Public\Business\Admin\Settings\Business\Notifications\NotificationPolicy::ready()){$this->error('Run all notification migrations first.');return self::FAILURE;}
        $scanner=app(OperationalNotificationScanner::class);$nextScan=0;$nextHealth=0;$nextRecovery=0;$nextOldest=0;
        do {
            if(app()->isDownForMaintenance()){if(!$this->option('watch'))return self::SUCCESS;sleep(2);continue;}
            $markHealth=time()>=$nextHealth;if($markHealth){$nextHealth=time()+60;NotificationHealth::mark('dispatch','started');}
            try{
                // Recover in bounded batches; only opaque Pusher invalidations can be retried after interruption.
                if(time()>=$nextRecovery){$queue->recover();$nextRecovery=time()+60;}
                $service->importPending(null,null,100);
                if($scanner->ready()){
                    // Operational scan is bounded and isolated from approval import/provider dispatch.
                    if(time()>=$nextScan){$nextScan=time()+15;NotificationHealth::mark('operations','started');try{$scanner->scan();$scanner->publishPending($service);NotificationHealth::mark('operations','success');}catch(\Throwable $e){NotificationHealth::mark('operations','error');$this->warn('Operational scan failed; run notifications:scan-operations for diagnostics.');}}
                }
                $batchStart=microtime(true);
                // Yield periodically to scans/maintenance. A provider call already in progress is not interrupted.
                for($i=0;$i<50&&microtime(true)-$batchStart<25;$i++){
                    if(app()->isDownForMaintenance())break;
                    // Oldest-first at least once per ten claims to avoid starvation by high-priority traffic.
                    $job=$queue->claim($nextOldest++%10===0);
                    if(!$job)break;
                    $status='skipped';$failure='no_longer_eligible';$transportStarted=false;
                    try{
                        $b=Business::where('is_active',true)->where('approval_status','Approved')->find($job->business_id);
                        $u=BusinessUser::where('business_id',$job->business_id)->where('is_active',true)->where('approval_status','Approved')->find($job->business_user_id);
                        $n=$b&&$u?$service->visible($b,$u)->where('notifications.business_id',$b->id)->whereKey($job->notification_id)->first():null;
                        $r=$n?DB::table('approval_requests')->where('business_id',$b->id)->where('id',$n->approval_request_id)->first():null;
                        $e=$n?DB::table('approval_events')->where('business_id',$b->id)->where('id',$n->approval_event_id)->first():null;
                        $current=$r&&$e&&(int)$e->approval_request_id===(int)$r->id&&(int)$e->recipient_id===(int)$u->id&&!$e->read_at&&(!in_array($e->event_type,['assigned','overdue'],true)||($r->approval_status==='Pending'&&(int)$r->current_assignee_id===(int)$u->id&&(int)$r->current_step===(int)$e->step_order));
                        if($n&&($n->operation_event_id??null)!==null)$current=DB::table('business_notification_operations')->where('business_id',$b->id)->where('id',$n->operation_event_id)->whereNotNull('processed_at')->exists();
                        if($n&&$n->category==='platform')$current=$u->isOwnerOf($b)&&(int)$u->role?->business_id===(int)$b->id&&$u->role?->is_active&&$u->role?->approval_status==='Approved';
                        if($n&&($n->category==='automation'||str_starts_with((string)$n->category,'owner-report-')))$current=app(NotificationAutomation::class)->current($service,$b,$u,$n);
                        if($n&&$current&&!$n->read_at&&$n->created_at->gte(now()->subDay())){$transportStarted=true;$status=$channels->send($job,$b,$u,$n);$failure=$status==='skipped'?'channel_not_eligible':null;}
                    }catch(\Throwable $ex){
                        // No secrets, endpoints, message body or provider response are written to logs.
                        $failure=$transportStarted?'provider_or_configuration_error':'preflight_error';
                        $status=NotificationDeliveryQueue::exceptionStatus((string)$job->channel,(int)$job->attempts,$transportStarted);
                    }
                    $receipt=$job->provider_receipt??[];
                    if(!$queue->finish($job,$status,$failure,is_array($receipt)?$receipt:[]))$this->warn('Delivery claim no longer current; review status.');
                }
                if($markHealth)NotificationHealth::mark('dispatch','success');
            }catch(\Throwable $e){NotificationHealth::mark('dispatch','error');$this->error('Notification dispatch failed. Check schema, permissions and provider configuration.');if(!$this->option('watch'))return self::FAILURE;}
            if($this->option('watch'))sleep(2);
        }while($this->option('watch'));
        return self::SUCCESS;
    }
}
