<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use Illuminate\Support\Facades\DB;

final class PhoneNotificationBudget
{
    public static function reserve(string $channel,int $business,int $user,string $phone): bool
    {
        // Persistent, global cost controls; failed/ambiguous attempts consume budget as well.
        $otp=$channel==='verify';$global=max(0,(int)config('business_notifications.phone.'.($otp?'daily_verification_limit':'daily_message_limit'),$otp?100:500));
        $limits=['global:'.($otp?'verify':'messages')=>$global,'user:'.$channel.':'.$business.':'.$user=>$otp?3:5,'number:'.$channel.':'.$phone=>$otp?5:10];
        $keys=[];foreach($limits as $key=>$limit)$keys[hash_hmac('sha256',$key,(string)config('app.key'))]=$limit;ksort($keys);$day=now('UTC')->toDateString();
        return DB::transaction(function()use($keys,$day){
            foreach($keys as $key=>$limit){DB::table('business_notification_phone_budgets')->insertOrIgnore(['bucket'=>$key,'utc_day'=>$day,'used'=>0]);$row=DB::table('business_notification_phone_budgets')->where('bucket',$key)->where('utc_day',$day)->lockForUpdate()->first();if(!$row||$row->used>=$limit)return false;}
            foreach($keys as $key=>$limit)DB::table('business_notification_phone_budgets')->where('bucket',$key)->where('utc_day',$day)->increment('used');return true;
        },3);
    }
}
