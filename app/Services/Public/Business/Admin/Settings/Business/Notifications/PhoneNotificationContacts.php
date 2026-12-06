<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use App\Models\{Business,BusinessUser};
use Illuminate\Support\Facades\{Crypt,DB,Schema};
use Illuminate\Support\{Carbon,Str};

final class PhoneNotificationContacts
{
    public const PHONES='business_notification_phones';
    public const CONSENTS='business_notification_phone_consents';
    public const CHANNELS=['whatsapp','sms'];
    private const EVENTS=[
        'whatsapp'=>['approval.assigned','approval.overdue','approval.escalated','approval.reassigned','ecommerce.order.received','inventory.low-stock','settings.branch-day.overdue','settings.business-day.overdue'],
        'sms'=>['approval.overdue','approval.escalated','settings.branch-day.overdue','settings.business-day.overdue'],
    ];
    public static function ready(): bool {return Schema::hasTable(self::PHONES)&&Schema::hasTable(self::CONSENTS)&&Schema::hasTable('business_notification_phone_budgets');}
    public static function allowed(string $channel,string $event): bool {return in_array($event,self::EVENTS[$channel]??[],true);}
    private static function owned(string $table,Business $b,BusinessUser $u){return DB::table($table)->where('business_id',$b->id)->where('business_user_id',$u->id);}
    private static function lockUser(Business $b,BusinessUser $u): void {BusinessUser::where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->whereKey($u->id)->lockForUpdate()->firstOrFail();}
    private static function clearPending(): array {return ['pending_phone'=>null,'pending_nonce'=>null,'pending_sid'=>null,'pending_session'=>null,'pending_expires_at'=>null,'pending_attempts'=>0,'checking'=>false];}
    private static function revoke(Business $b,BusinessUser $u): void {self::owned(self::CONSENTS,$b,$u)->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);}
    public static function active(Business $b,BusinessUser $u,string $channel)
    {
        $q=self::owned(self::CONSENTS,$b,$u)->where('channel',$channel)->whereNull('revoked_at');
        $p=self::owned(self::PHONES,$b,$u)->whereNotNull('verified_at')->whereNotNull('encrypted_phone')->where('expires_at','>',now())->first();
        if(!$p)return $q->whereRaw('1=0');
        try{$phone=Crypt::decryptString($p->encrypted_phone);if(!TwilioNotificationProvider::validPhone($phone)||!PhoneOptOut::permitted($channel,$phone))return $q->whereRaw('1=0');$block=PhoneOptOut::row($channel,$phone);}catch(\Throwable $e){return $q->whereRaw('1=0');}
        $q->where('phone_id',$p->id);if($block?->released_at)$q->where('consented_at','>',$block->released_at);return $q;
    }
    public function state(Business $b,BusinessUser $u,string $session): array
    {
        $state=['ready'=>self::ready(),'verified'=>false,'masked'=>null,'pending'=>false,'whatsapp'=>false,'sms'=>false,'blocked'=>[]];if(!$state['ready'])return $state;
        $p=self::owned(self::PHONES,$b,$u)->first();if(!$p)return $state;
        if($p->encrypted_phone&&$p->verified_at&&$p->expires_at&&Carbon::parse($p->expires_at)->gt(now())){try{$number=Crypt::decryptString($p->encrypted_phone);$state['masked']=substr($number,0,4).'••••'.substr($number,-4);$state['verified']=TwilioNotificationProvider::validPhone($number);}catch(\Throwable $e){}}
        $state['pending']=$p->pending_sid&&$p->pending_session===hash('sha256',$session)&&$p->pending_expires_at&&Carbon::parse($p->pending_expires_at)->gt(now())&&$p->pending_attempts<5&&!$p->checking;
        foreach(self::CHANNELS as $channel){$state[$channel]=$state['verified']&&self::active($b,$u,$channel)->exists();if($state['verified'])try{if(!PhoneOptOut::permitted($channel,$number))$state['blocked'][]=$channel;}catch(\Throwable $e){$state['blocked'][]=$channel;}}return $state;
    }
    public function start(Business $b,BusinessUser $u,string $session,string $phone,TwilioNotificationProvider $provider): bool
    {
        if(!TwilioNotificationProvider::verifyReady()||!TwilioNotificationProvider::validPhone($phone))return false;$nonce=(string)Str::uuid();$hash=hash('sha256',$session);
        $reserved=DB::transaction(function()use($b,$u,$phone,$nonce,$hash){
            self::lockUser($b,$u);$q=self::owned(self::PHONES,$b,$u);$prior=$q->lockForUpdate()->first();if($prior?->last_start_at&&Carbon::parse($prior->last_start_at)->gt(now()->subMinutes(2)))return false;
            if(!PhoneNotificationBudget::reserve('verify',(int)$b->id,(int)$u->id,$phone))return false;
            $data=['pending_phone'=>Crypt::encryptString($phone),'pending_nonce'=>$nonce,'pending_sid'=>null,'pending_session'=>$hash,'pending_expires_at'=>now()->addMinutes(10),'last_start_at'=>now(),'pending_attempts'=>0,'checking'=>false,'updated_at'=>now()];
            if($prior)$q->update($data);else DB::table(self::PHONES)->insert(['business_id'=>$b->id,'business_user_id'=>$u->id,'created_at'=>now()]+$data);return true;
        },3);if(!$reserved)return false;
        try{$sid=$provider->start($phone);}catch(\Throwable $e){return false;}
        return self::owned(self::PHONES,$b,$u)->where('pending_nonce',$nonce)->where('pending_session',$hash)->update(['pending_sid'=>$sid,'updated_at'=>now()])===1;
    }
    public function verify(Business $b,BusinessUser $u,string $session,string $code,TwilioNotificationProvider $provider): bool
    {
        if(!preg_match('/\A[0-9]{4,10}\z/',$code)||!TwilioNotificationProvider::verifyReady())return false;$hash=hash('sha256',$session);
        $p=DB::transaction(function()use($b,$u,$hash){self::lockUser($b,$u);$q=self::owned(self::PHONES,$b,$u);$p=$q->lockForUpdate()->first();if(!$p||!$p->pending_sid||!$p->pending_phone||$p->pending_session!==$hash||!$p->pending_expires_at||Carbon::parse($p->pending_expires_at)->lte(now())||$p->pending_attempts>=5||$p->checking)return null;$q->update(['checking'=>true,'pending_attempts'=>$p->pending_attempts+1,'updated_at'=>now()]);return $p;},3);if(!$p)return false;
        $ok=false;try{$phone=Crypt::decryptString($p->pending_phone);$ok=$provider->check($p->pending_sid,$phone,$code);}catch(\Throwable $e){}
        return DB::transaction(function()use($b,$u,$hash,$p,$ok){self::lockUser($b,$u);$q=self::owned(self::PHONES,$b,$u)->where('pending_nonce',$p->pending_nonce)->where('pending_session',$hash);$current=$q->lockForUpdate()->first();if(!$current)return false;
            if(!$ok||Carbon::parse($current->pending_expires_at)->lte(now())){$q->update(['checking'=>false,'updated_at'=>now()]);return false;}
            self::revoke($b,$u);$q->update(['encrypted_phone'=>$current->pending_phone,'verified_at'=>now(),'expires_at'=>now()->addDays(90),'updated_at'=>now()]+self::clearPending());return true;
        },3);
    }
    public function consent(Business $b,BusinessUser $u,string $channel,bool $enabled): bool
    {
        if(!in_array($channel,self::CHANNELS,true))return false;
        return DB::transaction(function()use($b,$u,$channel,$enabled){self::lockUser($b,$u);$consents=self::owned(self::CONSENTS,$b,$u)->where('channel',$channel)->whereNull('revoked_at');
            if(!$enabled){$consents->update(['revoked_at'=>now(),'updated_at'=>now()]);return true;}
            if(!TwilioNotificationProvider::configured($channel))return false;$p=self::owned(self::PHONES,$b,$u)->whereNotNull('verified_at')->where('expires_at','>',now())->lockForUpdate()->first();if(!$p||!$p->encrypted_phone||!TwilioNotificationProvider::validPhone(Crypt::decryptString($p->encrypted_phone)))return false;
            $phone=Crypt::decryptString($p->encrypted_phone);if(!PhoneOptOut::permitted($channel,$phone))return false;
            // Release at provider does not restore old ERP consent. An explicit toggle creates a fresh grant.
            if(!self::active($b,$u,$channel)->exists())$consents->update(['revoked_at'=>now(),'updated_at'=>now()]);
            if(!$consents->exists())DB::table(self::CONSENTS)->insert(['business_id'=>$b->id,'business_user_id'=>$u->id,'phone_id'=>$p->id,'channel'=>$channel,'consented_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);return true;
        },3);
    }
    public function forget(Business $b,BusinessUser $u): void
    {DB::transaction(function()use($b,$u){self::lockUser($b,$u);self::revoke($b,$u);self::owned(self::PHONES,$b,$u)->update(['encrypted_phone'=>null,'verified_at'=>null,'expires_at'=>null,'updated_at'=>now()]+self::clearPending());},3);}
    public function send(object $delivery,Business $b,BusinessUser $u,object $notice,TwilioNotificationProvider $provider): string
    {
        $channel=$delivery->channel;$event=(string)(((array)$notice->data)['event']??'');if(!self::ready()||!self::allowed($channel,$event)||!TwilioNotificationProvider::configured($channel)||Carbon::parse($notice->created_at)->lt(now()->subHour()))return 'skipped';
        $consent=self::active($b,$u,$channel)->where('id',$delivery->target_id)->where('consented_at','<',$notice->created_at)->first();if(!$consent)return 'skipped';
        $p=self::owned(self::PHONES,$b,$u)->where('id',$consent->phone_id)->where('expires_at','>',now())->first();if(!$p||!$p->encrypted_phone)return 'skipped';$number=Crypt::decryptString($p->encrypted_phone);if(!TwilioNotificationProvider::validPhone($number))return 'skipped';
        if(!PhoneNotificationBudget::reserve($channel,(int)$b->id,(int)$u->id,$number))return 'skipped';
        // Recheck consent immediately before provider I/O. An already accepted message cannot be recalled.
        if(!self::active($b,$u,$channel)->where('id',$consent->id)->exists())return 'skipped';if(!PhoneOptOut::permitted($channel,$number,(string)$consent->consented_at))return 'skipped';return $provider->send($channel,$number,$delivery);
    }
}
