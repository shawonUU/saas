<?php
namespace App\Console\Commands;
use App\Services\Authority\Admin\PlatformSettings\Notifications\Inbox\PlatformNoticeService;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationService,NotificationHealth};
use Illuminate\Console\Command;
final class PlatformNotifications extends Command
{
    protected $signature='notifications:platform';
    protected $description='Observe platform lifecycle events and publish owner-only platform notices';
    public function handle(PlatformNoticeService $platform,NotificationService $service): int
    {
        if(app()->isDownForMaintenance())return self::SUCCESS;
        if(!PlatformNoticeService::ready()||!$service->ready()){$this->error('Run Phase 7 migrations.');return self::FAILURE;}
        NotificationHealth::mark('platform','started');
        try{$scanned=$platform->scan();$published=$platform->publish($service);NotificationHealth::mark('platform','success');$this->info("Scanned: $scanned | Processed owner targets: $published");return self::SUCCESS;}
        catch(\Throwable $e){NotificationHealth::mark('platform','error');$this->error('Platform notification processing failed. Check database and migrations.');return self::FAILURE;}
    }
}
