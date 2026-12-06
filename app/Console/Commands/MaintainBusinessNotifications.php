<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationMaintenance,NotificationHealth,TwilioNotificationProvider};
use Illuminate\Console\Command;
final class MaintainBusinessNotifications extends Command
{
    protected $signature='notifications:maintain {--provider : Check Twilio status only} {--retention : Retire old transport metadata only}';
    protected $description='Read provider delivery receipts or apply opted-in notification metadata retention (never resends messages)';
    public function handle(NotificationMaintenance $maintenance,TwilioNotificationProvider $provider): int
    {
        if(app()->isDownForMaintenance())return self::SUCCESS;
        $poll=$this->option('provider');$retire=$this->option('retention');$ok=true;
        if($poll||!$retire){NotificationHealth::mark('provider','started');try{$r=$maintenance->poll($provider);$this->info('Provider status checks: '.$r['checked'].'; errors: '.$r['errors']);if($r['errors']){$ok=false;NotificationHealth::mark('provider','error');}else NotificationHealth::mark('provider','success');}catch(\Throwable $e){$ok=false;NotificationHealth::mark('provider','error');$this->error('Provider status monitor failed.');}}
        if($retire||!$poll){NotificationHealth::mark('retention','started');try{$n=$maintenance->retire();$this->info("Transport metadata retired: $n");NotificationHealth::mark('retention','success');}catch(\Throwable $e){$ok=false;NotificationHealth::mark('retention','error');$this->error('Metadata retention failed.');}}
        return $ok?self::SUCCESS:self::FAILURE;
    }
}
