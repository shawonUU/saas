<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use Illuminate\Support\Facades\{DB,Schema};
final class PhoneOptOut
{
    public const TABLE='notification_phone_suppressions';
    public static function ready(): bool{return Schema::hasTable(self::TABLE)&&Schema::hasTable('notification_phone_stop_receipts');}
    public static function hash(string $phone): string{return hash_hmac('sha256','notification-suppression:'.$phone,(string)config('app.key'));}
    public static function row(string $channel,string $phone): ?object {if(!self::ready())throw new \RuntimeException('Phone suppression migration required');return DB::table(self::TABLE)->where('channel',$channel)->where('phone_hash',self::hash($phone))->first();}
    public static function permitted(string $channel,string $phone,?string $consentedAt=null): bool
    {
        $row=self::row($channel,$phone);if(!$row)return true;if(!$row->released_at)return false;
        return $consentedAt===null||\Illuminate\Support\Carbon::parse($consentedAt)->gt(\Illuminate\Support\Carbon::parse($row->released_at));
    }
    public static function block(string $channel,string $phone,?string $sid=null): void
    {
        if(!in_array($channel,['sms','whatsapp'],true)||!preg_match('/\A\+[1-9][0-9]{7,14}\z/',$phone))throw new \InvalidArgumentException('Invalid phone suppression');
        if(!self::ready())throw new \RuntimeException('Phone suppression migration required');
        DB::transaction(function()use($channel,$phone,$sid){
            if($sid!==null&&!DB::table('notification_phone_stop_receipts')->insertOrIgnore(['message_sid'=>$sid,'received_at'=>now()]))return;
            DB::table(self::TABLE)->upsert([['channel'=>$channel,'phone_hash'=>self::hash($phone),'blocked_at'=>now(),'released_at'=>null]],['channel','phone_hash'],['blocked_at','released_at']);
        },3);
    }
    public static function release(string $channel,string $phone): bool
    {if(!self::ready())throw new \RuntimeException('Phone suppression migration required');return DB::table(self::TABLE)->where('channel',$channel)->where('phone_hash',self::hash($phone))->whereNull('released_at')->update(['released_at'=>now()])===1;}
}
