<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Public\Ecommerce\Account\Notifications\CustomerOrderNotifications;
use Illuminate\Console\Command;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\NotificationHealth;
final class ScanCustomerNotifications extends Command
{
    protected $signature='notifications:customers';protected $description='Collect committed customer order milestones';
    public function handle(CustomerOrderNotifications $service): int {if(app()->isDownForMaintenance())return self::SUCCESS;NotificationHealth::mark('customers','started');try{$this->info('Customer notices created: '.$service->scan());NotificationHealth::mark('customers','success');return self::SUCCESS;}catch(\Throwable $e){NotificationHealth::mark('customers','error');logger()->warning('Customer notification scan failed.');$this->error('Customer notification scan failed. Check notification migrations and source schema.');return self::FAILURE;}}
}
