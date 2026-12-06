<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use Illuminate\Support\Facades\DB;
final class NotificationHealth
{
    public static function mark(string $component,string $stage): void
    {
        if(!in_array($component,['dispatch','automation','provider','retention','platform','operations','customers'],true)||!in_array($stage,['started','success','error'],true))return;
        try{if(!NotificationAutomation::ready())return;$column=match($stage){'started'=>'last_started_at','success'=>'last_success_at','error'=>'last_error_at'};DB::table('business_notification_health')->upsert([['component'=>$component,$column=>now()]],['component'],[$column]);}catch(\Throwable $e){/* Health telemetry must never block notification delivery. */}
    }
    public static function read(): array
    {return NotificationAutomation::ready()?DB::table('business_notification_health')->get()->keyBy('component')->all():[];}
}
