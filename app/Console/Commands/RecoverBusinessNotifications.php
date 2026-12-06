<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationService,NotificationDeliveryQueue};
use Illuminate\Console\Command;
final class RecoverBusinessNotifications extends Command
{
    protected $signature='notifications:recover {--apply : Apply one bounded safe recovery pass}';
    protected $description='Inspect interrupted/expired notification jobs; only Pusher invalidations can be retried after interruption';
    public function handle(NotificationService $service,NotificationDeliveryQueue $queue): int
    {
        if(!$service->ready()){$this->error('Notification migrations required.');return self::FAILURE;}
        try{
            $counts=$queue->counts();$this->table(['Queue metric','Value'],collect($counts)->map(fn($v,$k)=>[$k,$v??'none'])->values()->all());
            if(!$this->option('apply')){$this->info('Read-only check. Use --apply for a bounded recovery pass.');return self::SUCCESS;}
            if(app()->isDownForMaintenance()){$this->error('Recovery paused in maintenance mode.');return self::FAILURE;}
            $this->table(['Recovery result','Count'],collect($queue->recover())->map(fn($v,$k)=>[$k,$v])->values()->all());
            $this->info('No provider messages were sent. Uncertain paid/push/email deliveries are never automatically resent.');return self::SUCCESS;
        }catch(\Throwable $e){$this->error('Recovery failed. Check notification schema and database access.');return self::FAILURE;}
    }
}
