<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationAutomation,NotificationHealth,NotificationService};
use Illuminate\Console\Command;
final class AutomateBusinessNotifications extends Command
{
    protected $signature='notifications:automate';
    protected $description='Generate due business notification summaries and pending approval reminders';
    public function handle(NotificationAutomation $automation,NotificationService $service): int
    {
        if(app()->isDownForMaintenance())return self::SUCCESS;
        NotificationHealth::mark('automation','started');
        try{$runs=$automation->run($service);NotificationHealth::mark('automation','success');$this->info("Completed automation occurrences: $runs");return self::SUCCESS;}
        catch(\Throwable $e){NotificationHealth::mark('automation','error');$this->error('Automation failed. Check notification migrations and business settings.');return self::FAILURE;}
    }
}
