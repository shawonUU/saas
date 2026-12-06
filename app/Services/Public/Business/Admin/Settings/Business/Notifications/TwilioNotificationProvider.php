<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use Illuminate\Support\Facades\Http;

final class TwilioNotificationProvider
{
    public const BODY='ERP alert: You have a new important notification. Sign in to your ERP portal to review it. Manage alerts in Notifications.';
    private static function value(string $key): string {return (string)config('business_notifications.phone.'.$key,'');}
    private static function sid(string $value,string $prefix): bool {return preg_match('/\A'.$prefix.'[a-fA-F0-9]{32}\z/',$value)===1;}
    public static function validPhone(string $number): bool
    {
        if(!preg_match('/\A\+[1-9][0-9]{7,14}\z/',$number))return false;
        if(str_starts_with($number,'+880')&&!preg_match('/\A\+8801[0-9]{9}\z/',$number))return false;
        foreach(explode(',',self::value('allowed_prefixes')) as $prefix){$prefix=trim($prefix);if(preg_match('/\A\+[1-9][0-9]{0,5}\z/',$prefix)&&str_starts_with($number,$prefix))return true;}return false;
    }
    public static function normalize(string $number): string
    {$n=preg_replace('/[ ()-]/','',trim($number));if(preg_match('/\A01[0-9]{9}\z/',$n))$n='+88'.$n;return $n;}
    private static function credentials(): bool {return self::sid(self::value('account_sid'),'AC')&&self::sid(self::value('api_key_sid'),'SK')&&self::value('api_key_secret')!=='';}
    public static function verifyReady(): bool {return self::credentials()&&(bool)config('business_notifications.phone.verify_enabled')&&self::sid(self::value('verify_service_sid'),'VA');}
    public static function configured(string $channel): bool
    {
        if(!self::credentials())return false;
        if($channel==='sms')return (bool)config('business_notifications.phone.sms_enabled')&&self::sid(self::value('sms_service_sid'),'MG');
        if($channel==='whatsapp')return (bool)config('business_notifications.phone.whatsapp_enabled')&&self::sid(self::value('whatsapp_service_sid'),'MG')&&self::sid(self::value('whatsapp_content_sid'),'HX')&&preg_match('/\Awhatsapp:\+[1-9][0-9]{7,14}\z/',self::value('whatsapp_from'))===1;
        return false;
    }
    private function post(string $url,array $data): array
    {
        try{$r=Http::asForm()->withBasicAuth(self::value('api_key_sid'),self::value('api_key_secret'))->connectTimeout(4)->timeout(12)->withoutRedirecting()->post($url,$data);if(!$r->successful())return [];return is_array($r->json())?$r->json():[];}catch(\Throwable $e){throw new \RuntimeException('phone_provider_unavailable');}
    }
    private function verifyUrl(string $suffix): string {return 'https://verify.twilio.com/v2/Services/'.self::value('verify_service_sid').'/'.$suffix;}
    public function start(string $phone): string
    {
        if(!self::verifyReady()||!self::validPhone($phone))throw new \RuntimeException('verify_unavailable');
        $r=$this->post($this->verifyUrl('Verifications'),['To'=>$phone,'Channel'=>'sms']);
        if(($r['status']??null)!=='pending'||($r['to']??null)!==$phone||($r['service_sid']??null)!==self::value('verify_service_sid')||!self::sid((string)($r['sid']??''),'VE'))throw new \RuntimeException('verification_not_started');return $r['sid'];
    }
    public function check(string $sid,string $phone,string $code): bool
    {
        if(!self::verifyReady()||!self::validPhone($phone)||!self::sid($sid,'VE'))return false;
        $r=$this->post($this->verifyUrl('VerificationCheck'),['VerificationSid'=>$sid,'Code'=>$code]);return ($r['status']??null)==='approved'&&($r['sid']??null)===$sid&&($r['to']??null)===$phone&&($r['service_sid']??null)===self::value('verify_service_sid');
    }
    public static function receipt(array $r): ?array
    {
        $sid=(string)($r['sid']??'');$status=$r['status']??null;
        if(!preg_match('/\A(?:SM|MM)[a-fA-F0-9]{32}\z/',$sid)||!in_array($status,['accepted','scheduled','queued','sending','sent','delivered','read','failed','undelivered','canceled'],true))return null;
        $code=$r['error_code']??null;return ['sid'=>$sid,'status'=>$status,'error_code'=>is_numeric($code)&&((int)$code>=0)&&((int)$code<=9999999)?(int)$code:null];
    }
    public function messageStatus(string $sid): ?array
    {
        if(!self::credentials()||!preg_match('/\A(?:SM|MM)[a-fA-F0-9]{32}\z/',$sid))return null;
        $r=Http::withBasicAuth(self::value('api_key_sid'),self::value('api_key_secret'))->connectTimeout(4)->timeout(8)->withoutRedirecting()->get('https://api.twilio.com/2010-04-01/Accounts/'.self::value('account_sid').'/Messages/'.$sid.'.json');
        if(!$r->successful())return null;$body=$r->json();if(!is_array($body)||($body['account_sid']??null)!==self::value('account_sid')||($body['sid']??null)!==$sid)return null;
        return self::receipt($body);
    }
    public function send(string $channel,string $phone,?object $delivery=null): string
    {
        if(!self::configured($channel)||!self::validPhone($phone))return 'skipped';
        $data=$channel==='sms'?['To'=>$phone,'MessagingServiceSid'=>self::value('sms_service_sid'),'Body'=>self::BODY]:['To'=>'whatsapp:'.$phone,'From'=>self::value('whatsapp_from'),'MessagingServiceSid'=>self::value('whatsapp_service_sid'),'ContentSid'=>self::value('whatsapp_content_sid')];
        try{$response=Http::asForm()->withBasicAuth(self::value('api_key_sid'),self::value('api_key_secret'))->connectTimeout(4)->timeout(12)->withoutRedirecting()->post('https://api.twilio.com/2010-04-01/Accounts/'.self::value('account_sid').'/Messages.json',$data);}catch(\Throwable $e){throw new \RuntimeException('phone_provider_unavailable');}
        if(!$response->successful()){
            if(in_array((int)$response->json('code'),[21610,30630],true)){PhoneOptOut::block($channel,$phone);return 'failed';}
            throw new \RuntimeException('phone_provider_not_accepted');
        }
        $r=$response->json();if(!is_array($r))throw new \RuntimeException('phone_provider_not_accepted');
        $receipt=self::receipt($r);if(!$receipt)throw new \RuntimeException('phone_provider_not_accepted');
        if($delivery)$delivery->provider_receipt=$receipt;
        if(in_array($receipt['error_code'],[21610,30630],true)){PhoneOptOut::block($channel,$phone);return 'failed';}
        return in_array($receipt['status'],['failed','undelivered','canceled'],true)?'failed':'accepted';
    }
}
