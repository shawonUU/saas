<?php
namespace App\Console\Commands;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{PhoneOptOut,TwilioNotificationProvider};
use Illuminate\Console\Command;
final class ManageNotificationPhoneOptOut extends Command
{
    protected $signature='notifications:phone-optout {channel : sms or whatsapp} {action : block or release}';protected $description='Manage platform-wide phone suppression; release requires confirmed provider re-opt-in';
    public function handle(): int
    {
        $channel=$this->argument('channel');$action=$this->argument('action');if(!in_array($channel,['sms','whatsapp'],true)||!in_array($action,['block','release'],true)){ $this->error('Invalid channel/action');return self::FAILURE;}
        $phone=TwilioNotificationProvider::normalize((string)$this->secret('Recipient number in E.164 format'));if(!preg_match('/\A\+[1-9][0-9]{7,14}\z/',$phone)){ $this->error('Invalid phone number');return self::FAILURE;}
        if($action==='block'){PhoneOptOut::block($channel,$phone);$this->info('Suppression recorded for this channel.');}
        else{if(!$this->confirm('Have you verified the recipient explicitly opted in again at the provider? This will not restore their old ERP consent.',false))return self::FAILURE;$this->info(PhoneOptOut::release($channel,$phone)?'Released. Fresh ERP consent still required.':'No active suppression found.');}
        return self::SUCCESS;
    }
}
