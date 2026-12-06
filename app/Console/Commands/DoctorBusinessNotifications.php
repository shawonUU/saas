<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationService,NotificationChannels,NotificationDeliveryQueue,NotificationPolicy,NotificationAutomation,NotificationHealth,OperationalNotificationScanner,MobilePushDevices,MobilePushChannel,PhoneNotificationContacts,PhoneOptOut,TwilioNotificationProvider};
use App\Services\Authority\Admin\PlatformSettings\Notifications\Inbox\PlatformNoticeService;
use App\Services\Authority\Admin\PlatformSettings\Notifications\ChannelAccess\AuthorityChannelPolicy;
use App\Services\Public\Business\Public\Ecommerce\Account\Notifications\CustomerOrderNotifications;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Carbon;

/** Read-only checks. No provider calls, no secret values, no database writes. */
final class DoctorBusinessNotifications extends Command
{
    protected $signature='notifications:doctor {--live : Require recent worker and scheduler heartbeats}';
    protected $description='Check notification schema, provider configuration, queue age and scheduler readiness without sending messages';
    public function handle(NotificationService $service,OperationalNotificationScanner $operations,NotificationDeliveryQueue $queue): int
    {
        $rows=[];$errors=0;
        $add=function(string $name,string $status,string $detail='')use(&$rows,&$errors){$rows[]=[$name,$status,$detail];if($status==='FAIL')$errors++;};
        try{
            foreach(['Core'=>$service->ready(),'Operations'=>$operations->ready(),'Mobile devices'=>MobilePushDevices::ready(),'Phone consent'=>PhoneNotificationContacts::ready(),'Event rules'=>NotificationPolicy::ready(),'Automation'=>NotificationAutomation::ready(),'Authority'=>PlatformNoticeService::ready()&&AuthorityChannelPolicy::ready(),'Customer notices'=>CustomerOrderNotifications::ready(),'Phone suppression'=>PhoneOptOut::ready()] as $name=>$ready)$add($name.' schema',$ready?'OK':'FAIL',$ready?'Present':'Run required migrations');
            foreach(['notice_delivery_stale_idx','notice_delivery_age_idx','notice_delivery_due_tenant_idx','notice_delivery_tenant_date_idx','notice_delivery_global_date_idx'] as $index)$add($index,Schema::hasTable(NotificationDeliveryQueue::TABLE)&&Schema::hasIndex(NotificationDeliveryQueue::TABLE,$index)?'OK':'FAIL');
            foreach(['notifications'=>'notice_recipient_time_idx','approval_events'=>'notice_approval_import_idx'] as $table=>$index)$add($index,Schema::hasTable($table)&&Schema::hasIndex($table,$index)?'OK':'FAIL');
            if($errors){$this->table(['Check','Status','Detail'],$rows);return self::FAILURE;}
            $enabled=[
                'Pusher'=>[(bool)config('business_notifications.pusher.enabled'),NotificationChannels::pusherReady()&&is_file(public_path('js/pusher.min.js'))],
                'Browser push'=>[(bool)config('business_notifications.web_push.enabled'),NotificationChannels::pushReady()&&function_exists('curl_init')&&function_exists('openssl_sign')],
                'Mobile push'=>[(bool)config('business_notifications.mobile_push.enabled'),MobilePushChannel::configured()],
                'Email'=>[(bool)config('business_notifications.email.enabled'),!in_array(config('mail.default'),[null,'log','array'],true)&&is_array(config('mail.mailers.'.config('mail.default')))],
                'Phone verification'=>[(bool)config('business_notifications.phone.verify_enabled'),TwilioNotificationProvider::verifyReady()],
                'WhatsApp'=>[(bool)config('business_notifications.phone.whatsapp_enabled'),TwilioNotificationProvider::configured('whatsapp')],
                'SMS'=>[(bool)config('business_notifications.phone.sms_enabled'),TwilioNotificationProvider::configured('sms')],
                'Twilio receipt polling'=>[(bool)config('business_notifications.phone.status_monitor_enabled'),TwilioNotificationProvider::configured('sms')||TwilioNotificationProvider::configured('whatsapp')],
                'Twilio STOP webhook'=>[(bool)config('business_notifications.phone.optout_webhook_enabled'),class_exists(\Twilio\Security\RequestValidator::class)&&str_starts_with((string)config('business_notifications.phone.optout_webhook_url'),'https://')&&!empty(config('business_notifications.phone.auth_token'))&&TwilioNotificationProvider::configured('sms')],
            ];
            foreach($enabled as $name=>[$on,$ready])$add($name,!$on?'OFF':($ready?'OK':'FAIL'),!$on?'Optional channel disabled':($ready?'Configuration present; live delivery not verified':'Review provider settings/dependencies'));
            if(app()->environment('production')&&config('app.debug'))$add('APP_DEBUG','FAIL','Disable debug in production');
            if($this->option('live')&&app()->isDownForMaintenance())$add('Application','FAIL','Maintenance mode enabled');
            $add('Dispatch scheduling','INFO',config('business_notifications.dispatch_schedule_fallback',true)?'One-shot fallback enabled; use scheduler-only or intentional recovery':'Dedicated watcher must be supervised');
            $health=NotificationHealth::read();
            $components=['dispatch'=>5,'operations'=>5,'automation'=>5,'platform'=>5,'customers'=>5];
            if(config('business_notifications.phone.status_monitor_enabled'))$components['provider']=30;
            foreach($components as $key=>$age){$h=$health[$key]??null;$ok=$h?->last_success_at&&(!$h->last_error_at||$h->last_success_at>=$h->last_error_at)&&Carbon::parse($h->last_success_at)->gte(now()->subMinutes($age));$add($key.' heartbeat',$ok?'OK':($this->option('live')?'FAIL':'WARN'),$ok?'Recent success':'Start/check scheduler or worker');}
            $h=$health['retention']??null;$ok=$h?->last_success_at&&(!$h->last_error_at||$h->last_success_at>=$h->last_error_at)&&Carbon::parse($h->last_success_at)->gte(now()->subHours(26));$add('Retention heartbeat',$ok?'OK':'WARN',$ok?'Recent success':'Check daily scheduler; first run may not be due');
            $counts=$queue->counts();$late=$counts['oldest_due']&&Carbon::parse($counts['oldest_due'])->lt(now()->subMinutes(5));
            $add('Due queue',$late?'WARN':'OK',(string)$counts['due'].' due; oldest due '.($counts['oldest_due']??'none'));
            foreach(['stale','expired','exhausted','uncertain'] as $key)$add($key.' deliveries',$counts[$key]?'WARN':'OK',(string)$counts[$key]);
            $approval=DB::table('approval_events')->whereNull('notification_synced_at')->where('notification_retry_at','>',now())->count();$op=DB::table('business_notification_operations')->whereNull('processed_at')->where('retry_at','>',now())->count();
            $add('Delayed source imports',($approval+$op)?'WARN':'OK',"Approval: $approval; operation: $op");
            $this->table(['Check','Status','Detail'],$rows);
            $this->line('Readiness checks only. No delivery was attempted. Review WARN rows; provider acceptance is not confirmed delivery.');
            return $errors?self::FAILURE:self::SUCCESS;
        }catch(\Throwable $e){$this->error('Notification readiness check failed. Check database connection, schema and configuration. No provider requests sent.');return self::FAILURE;}
    }
}
