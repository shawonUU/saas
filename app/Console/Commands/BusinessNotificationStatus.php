<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationService,NotificationChannels,MobilePushDevices,MobilePushChannel,PhoneNotificationContacts,TwilioNotificationProvider};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
class BusinessNotificationStatus extends Command
{
    protected $signature='notifications:status';
    protected $description='Read-only notification schema and delivery status (no credentials or messages)';
    public function handle(NotificationService $service): int
    {
        if(!$service->ready()){$this->error('Notification migration required.');return self::FAILURE;}
        $this->info('In-app storage: ready');
        $this->line('Pusher PHP: '.(NotificationChannels::pusherReady()?'configured':'disabled or not configured'));
        $this->line('Pusher browser client: '.(is_file(public_path('js/pusher.min.js'))?'present':'missing'));
        $this->line('Web Push: '.(NotificationChannels::pushReady()?'configured':'disabled or not configured'));
        $this->line('Email: '.(config('business_notifications.email.enabled')?'enabled (transport not tested)':'disabled'));
        if(app(\App\Services\Public\Business\Admin\Settings\Business\Notifications\OperationalNotificationScanner::class)->ready()){
            $this->line('Operational pending: '.DB::table('business_notification_operations')->whereNull('processed_at')->count());
            $this->line('Operational delayed retries: '.DB::table('business_notification_operations')->whereNull('processed_at')->where('retry_at','>',now())->count());
            $this->table(['Operational event','Collected'],DB::table('business_notification_operations')->selectRaw('event_type, COUNT(*) as total')->groupBy('event_type')->get()->map(fn($r)=>[$r->event_type,$r->total])->all());
        }else $this->line('Operational events: Phase 2 migration required');
        $this->line('Mobile Push: '.(MobilePushDevices::ready()?(MobilePushChannel::configured()?'configured (provider not tested)':'disabled or not configured'):'Phase 3 migration required'));
        if(MobilePushDevices::ready())$this->line('Active mobile devices: '.DB::table(MobilePushDevices::TABLE)->whereNull('revoked_at')->where('expires_at','>',now())->count());
        $this->line('Phone verification: '.(PhoneNotificationContacts::ready()?(TwilioNotificationProvider::verifyReady()?'configured (provider not tested)':'disabled or not configured'):'Phase 4 migration required'));
        foreach(PhoneNotificationContacts::CHANNELS as $channel)$this->line(strtoupper($channel).': '.(PhoneNotificationContacts::ready()&&TwilioNotificationProvider::configured($channel)?'configured (provider not tested)':'disabled or not configured'));
        $this->line('Pending imports: '.DB::table('approval_events')->whereNull('notification_synced_at')->count());
        $this->line('Delayed failed imports: '.DB::table('approval_events')->whereNull('notification_synced_at')->where('notification_retry_at','>',now())->count());
        $this->table(['Channel','Status','Count'],DB::table('business_notification_deliveries')->selectRaw('channel, status, COUNT(*) as total')->groupBy('channel','status')->get()->map(fn($r)=>[$r->channel,$r->status,$r->total])->all());
        if(\App\Services\Public\Business\Admin\Settings\Business\Notifications\NotificationAutomation::ready()){
            $health=\App\Services\Public\Business\Admin\Settings\Business\Notifications\NotificationHealth::read();
            $this->table(['Component','Last started','Last success','Last error'],array_map(fn($c)=>[$c,$health[$c]->last_started_at??'—',$health[$c]->last_success_at??'—',$health[$c]->last_error_at??'—'],['dispatch','operations','automation','platform','customers','provider','retention']));
            $this->line('Oldest due queued delivery: '.(DB::table('business_notification_deliveries')->where('status','queued')->where('available_at','<=',now())->min('created_at')??'none'));
            $this->line('Provider status monitor: '.(config('business_notifications.phone.status_monitor_enabled')?'enabled':'disabled'));
            $this->table(['Twilio status','Count'],DB::table('business_notification_deliveries')->whereNotNull('provider_status')->selectRaw('provider_status, COUNT(*) AS total')->groupBy('provider_status')->get()->map(fn($r)=>[$r->provider_status,$r->total])->all());
        }else $this->line('Automation: Phase 6 migration required');
        $this->line('Provider accepted is not proof of device delivery. Uncertain deliveries require manual review.');
        return self::SUCCESS;
    }
}
