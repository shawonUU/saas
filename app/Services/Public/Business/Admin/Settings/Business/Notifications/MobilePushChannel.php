<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;

use App\Models\{Business,BusinessUser};
use Illuminate\Support\Facades\{Crypt,DB,Http};

final class MobilePushChannel
{
    private ?string $accessToken=null;
    private int $accessUntil=0;
    public static function configured(): bool
    {
        $c=config('business_notifications.mobile_push',[]);$file=$c['credentials']??null;
        return (bool)($c['enabled']??false)&&is_string($file)&&$file!==''&&is_file($file)&&is_readable($file)&&function_exists('openssl_sign')&&preg_match('/\A[a-z][a-z0-9-]{4,29}\z/',(string)($c['project_id']??''))===1;
    }
    private static function base64url(string $data): string {return rtrim(strtr(base64_encode($data),'+/','-_'),'=');}
    private function accessToken(): string
    {
        if($this->accessToken&&$this->accessUntil>time()+60)return $this->accessToken;
        // A private, server-configured service account file, never a URL or user-supplied credential.
        $file=config('business_notifications.mobile_push.credentials');$real=realpath($file);
        $public=realpath(public_path());
        if(!$real||($public&&str_starts_with(strtolower(str_replace('\\','/',$real)),rtrim(strtolower(str_replace('\\','/',$public)),'/').'/'))||filesize($real)>65536)throw new \RuntimeException('fcm_credentials_invalid');
        $cred=json_decode(file_get_contents($real),true,512,JSON_THROW_ON_ERROR);
        if(($cred['type']??null)!=='service_account'||!filter_var($cred['client_email']??'',FILTER_VALIDATE_EMAIL)||empty($cred['private_key']))throw new \RuntimeException('fcm_credentials_invalid');
        $now=time();$aud='https://oauth2.googleapis.com/token';
        $jwt=self::base64url(json_encode(['alg'=>'RS256','typ'=>'JWT'],JSON_THROW_ON_ERROR)).'.'.self::base64url(json_encode(['iss'=>$cred['client_email'],'scope'=>'https://www.googleapis.com/auth/firebase.messaging','aud'=>$aud,'iat'=>$now,'exp'=>$now+3600],JSON_THROW_ON_ERROR));
        if(!openssl_sign($jwt,$sig,$cred['private_key'],OPENSSL_ALGO_SHA256))throw new \RuntimeException('fcm_signing_failed');
        $r=Http::asForm()->acceptJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects'=>false])->post($aud,['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt.'.'.self::base64url($sig)]);
        $token=$r->json('access_token');$ttl=(int)$r->json('expires_in');
        if(!$r->successful()||!is_string($token)||$token===''||$ttl<1)throw new \RuntimeException('fcm_oauth_failed');
        $this->accessToken=$token;$this->accessUntil=$now+min(3600,$ttl);return $token;
    }
    public function send(object $delivery,Business $b,BusinessUser $u): string
    {
        if(!self::configured()||!MobilePushDevices::ready())return 'skipped';
        $lookup=MobilePushDevices::active($b,$u)->where('id',$delivery->target_id)->where('registered_at','<=',$delivery->created_at);
        $device=$lookup->first();if(!$device)return 'skipped';
        $token=Crypt::decryptString($device->encrypted_token);if(!MobilePushDevices::validToken($token))return 'skipped';
        $access=$this->accessToken();
        // Recheck after OAuth I/O: a logout/disable or rotation during token acquisition should skip the send.
        if(!(clone $lookup)->where('session_hash',$device->session_hash)->where('token_hash',$device->token_hash)->exists())return 'skipped';
        $project=config('business_notifications.mobile_push.project_id');
        $payload=['message'=>['token'=>$token,'notification'=>['title'=>'ERP notification','body'=>'You have a new notification. Open your business portal.'],'data'=>['type'=>'erp.notifications.changed'],'android'=>['ttl'=>'900s','priority'=>'normal'],'apns'=>['headers'=>['apns-expiration'=>(string)(time()+900),'apns-push-type'=>'alert','apns-priority'=>'10']]]];
        $r=Http::withToken($access)->asJson()->acceptJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects'=>false])->post('https://fcm.googleapis.com/v1/projects/'.$project.'/messages:send',$payload);
        if($r->successful()&&is_string($r->json('name'))&&$r->json('name')!=='')return 'accepted';
        // Only a documented FCM UNREGISTERED error proves the specific token is invalid.
        foreach((array)$r->json('error.details',[]) as $detail){
            if($r->status()===404&&($detail['@type']??null)==='type.googleapis.com/google.firebase.fcm.v1.FcmError'&&($detail['errorCode']??null)==='UNREGISTERED'){
                DB::table(MobilePushDevices::TABLE)->where('id',$device->id)->where('session_hash',$device->session_hash)->where('token_hash',$device->token_hash)->where('registered_at',$device->registered_at)->update(['revoked_at'=>now(),'updated_at'=>now()]);return 'expired';
            }
        }
        if($r->status()===401){$this->accessToken=null;$this->accessUntil=0;}
        // Preserve the existing worker's conservative uncertain/no automatic resend policy.
        throw new \RuntimeException('fcm_provider_error');
    }
}
