<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationService,OperationalNotificationScanner,NotificationHealth};
use Illuminate\Console\Command;
class ScanOperationalNotifications extends Command
{
    protected $signature='notifications:scan-operations';
    protected $description='Collect committed operational events and publish in-app notifications (no provider calls)';
    public function handle(OperationalNotificationScanner $scanner,NotificationService $service): int
    {
        if(!$scanner->ready()||!$service->ready()){$this->error('Install and migrate notification Phases 1 and 2.');return self::FAILURE;}
        if(app()->isDownForMaintenance()){$this->error('Application is in maintenance mode.');return self::FAILURE;}
        NotificationHealth::mark('operations','started');
        try{$this->info('New operational events: '.$scanner->scan());$this->info('Events processed or attempted: '.$scanner->publishPending($service));NotificationHealth::mark('operations','success');}
        catch(\Throwable $e){NotificationHealth::mark('operations','error');$this->error('Operational scan failed. Check logs for event types and schema/database prerequisites (no provider calls made).');return self::FAILURE;}
        return self::SUCCESS;
    }
}
