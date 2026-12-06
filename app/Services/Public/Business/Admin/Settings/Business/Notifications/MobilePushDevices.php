<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;

use App\Models\{Business,BusinessUser};
use Illuminate\Support\Facades\{Crypt,DB,Schema};

final class MobilePushDevices
{
    public const TABLE='business_mobile_push_devices';
    public static function ready(): bool {return Schema::hasTable(self::TABLE);}
    public static function validToken(string $token): bool {return preg_match('/\A[A-Za-z0-9_:\-]{20,4096}\z/',$token)===1;}
    public static function owned(Business $b,BusinessUser $u)
    {return DB::table(self::TABLE)->where('business_id',$b->id)->where('business_user_id',$u->id);}
    public static function active(Business $b,BusinessUser $u)
    {return self::owned($b,$u)->whereNull('revoked_at')->where('expires_at','>',now());}
    private static function expiration() {return now()->addMinutes(max(1,(int)config('session.lifetime',120)));}
    public function register(Business $b,BusinessUser $u,string $session,string $platform,string $token): void
    {
        abort_unless((int)$u->business_id===(int)$b->id&&$u->is_active&&$u->approval_status==='Approved',403);
        abort_unless(self::validToken($token)&&in_array($platform,['android','ios'],true),422,'Invalid device.');
        $hash=hash('sha256',$token);
        DB::transaction(function()use($b,$u,$session,$platform,$token,$hash){
            // Serialize opt-in and revoke-all for this account. Unique token hash prevents cross-account reuse.
            BusinessUser::where('business_id',$b->id)->whereKey($u->id)->lockForUpdate()->firstOrFail();
            $prior=DB::table(self::TABLE)->where('token_hash',$hash)->lockForUpdate()->first();
            abort_if($prior&&((int)$prior->business_id!==(int)$b->id||(int)$prior->business_user_id!==(int)$u->id),409,'Delete the old FCM token and enable again.');
            $isActive=$prior&&!$prior->revoked_at&&\Illuminate\Support\Carbon::parse($prior->expires_at)->gt(now());
            abort_if(!$isActive&&self::active($b,$u)->count()>=10,422,'Device limit reached. Disable unused devices first.');
            $values=['business_id'=>$b->id,'business_user_id'=>$u->id,'session_hash'=>hash('sha256',$session),'platform'=>$platform,'encrypted_token'=>Crypt::encryptString($token),'registered_at'=>$isActive&&hash_equals($prior->session_hash,hash('sha256',$session))?$prior->registered_at:now(),'expires_at'=>self::expiration(),'revoked_at'=>null,'updated_at'=>now()];
            if($prior)self::owned($b,$u)->where('id',$prior->id)->update($values);
            else {
                DB::table(self::TABLE)->insertOrIgnore(['token_hash'=>$hash,'created_at'=>now()]+$values);
                abort_unless(self::owned($b,$u)->where('token_hash',$hash)->exists(),409,'Delete the old FCM token and enable again.');
            }
        },3);
    }
    public function refresh(Business $b,BusinessUser $u,string $session,string $token): bool
    {
        $q=self::active($b,$u)->where('session_hash',hash('sha256',$session))->where('token_hash',hash('sha256',$token));
        // An expired/revoked token cannot be silently re-enabled.
        $q->update(['expires_at'=>self::expiration(),'updated_at'=>now()]);return $q->exists();
    }
    public function revoke(Business $b,BusinessUser $u,string $session,string $token): void
    {self::owned($b,$u)->where('session_hash',hash('sha256',$session))->where('token_hash',hash('sha256',$token))->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);}
    public function revokeAll(Business $b,BusinessUser $u): void
    {
        DB::transaction(function()use($b,$u){BusinessUser::where('business_id',$b->id)->whereKey($u->id)->lockForUpdate()->firstOrFail();self::owned($b,$u)->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);},3);
    }
}
