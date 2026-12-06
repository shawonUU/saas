<?php
namespace App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications;
use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\PhoneOptOut;
use Illuminate\Http\Request;
final class ProviderOptOutController extends Controller
{
    public function __invoke(Request $r)
    {
        abort_unless(config('business_notifications.phone.optout_webhook_enabled'),404);
        $url=(string)config('business_notifications.phone.optout_webhook_url');$secret=(string)config('business_notifications.phone.auth_token');
        abort_unless($secret!==''&&filter_var($url,FILTER_VALIDATE_URL)&&parse_url($url,PHP_URL_SCHEME)==='https'&&parse_url($url,PHP_URL_PATH)==='/notifications/twilio/opt-out'&&!parse_url($url,PHP_URL_QUERY)&&!parse_url($url,PHP_URL_FRAGMENT)&&!parse_url($url,PHP_URL_USER)&&class_exists(\Twilio\Security\RequestValidator::class),503);
        abort_unless($r->getHost()===parse_url($url,PHP_URL_HOST)&&!$r->getQueryString()&&str_starts_with((string)$r->header('Content-Type'),'application/x-www-form-urlencoded')&&strlen($r->getContent())<=65536,400);
        // Validate original POST values, not Laravel TrimStrings / ConvertEmptyStringsToNull output.
        parse_str($r->getContent(),$data);foreach($data as $v)abort_unless(is_string($v),400);
        $validator=new \Twilio\Security\RequestValidator($secret);
        abort_unless($validator->validate((string)$r->header('X-Twilio-Signature'),$url,$data),403);
        abort_unless(($data['AccountSid']??null)===config('business_notifications.phone.account_sid')&&($data['MessagingServiceSid']??null)===config('business_notifications.phone.sms_service_sid')&&preg_match('/\AMG[a-fA-F0-9]{32}\z/',(string)($data['MessagingServiceSid']??'')),403);
        if(($data['OptOutType']??null)==='STOP'){
            $phone=(string)($data['From']??'');$sid=(string)($data['MessageSid']??'');abort_unless(preg_match('/\A\+[1-9][0-9]{7,14}\z/',$phone)&&preg_match('/\ASM[a-fA-F0-9]{32}\z/',$sid),400);
            PhoneOptOut::block('sms',$phone,$sid);
        }
        // START/HELP intentionally do not re-enable application consent. No extra reply message.
        return response('<?xml version="1.0" encoding="UTF-8"?><Response/>',200,['Content-Type'=>'text/xml']);
    }
}
