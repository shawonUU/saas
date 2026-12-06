<?php
namespace App\Services\Authority\Admin\PlatformSettings\Notifications\ChannelAccess;
use Illuminate\Support\Facades\{DB,Schema};
final class AuthorityChannelPolicy
{
    public const CHANNELS=['pusher','web_push','mobile_push','email','whatsapp','sms'];
    public static function ready(): bool {return Schema::hasTable('authority_notification_channels');}
    public static function normalize(mixed $channels): array
    {return is_array($channels)?array_values(array_intersect(self::CHANNELS,array_filter($channels,'is_string'))):[];}
    public static function forBusiness(int $business): array
    {
        if(!self::ready())return [];
        $row=DB::table('authority_notification_channels')->where('business_id',$business)->first(['channels']);
        return $row?self::normalize(json_decode($row->channels,true)):self::CHANNELS;
    }
    public static function allows(int $business,string $channel): bool {return in_array($channel,self::forBusiness($business),true);}
}
