<?php
namespace App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\Dashboard;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Authority\Admin\PlatformSettings\Notifications\Inbox\PlatformNoticeService;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationHealth,NotificationDeliveryQueue};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class DashboardController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(PlatformNoticeService::ready(),503);$d=$request->validate(['business'=>'nullable|integer|min:1','days'=>'nullable|in:7,30,90','sms_rate'=>'nullable|numeric|min:0|max:100000','wa_rate'=>'nullable|numeric|min:0|max:100000','currency'=>'nullable|in:BDT,USD']);
        $days=(int)($d['days']??7);$businessId=(int)($d['business']??0);if($businessId)Business::findOrFail($businessId);
        $query=DB::table('business_notification_deliveries')->where('created_at','>=',now()->subDays($days));if($businessId)$query->where('business_id',$businessId);
        $summary=(clone $query)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status');
        $channels=(clone $query)->selectRaw('channel, COUNT(*) AS total, SUM(attempts) AS attempts, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS accepted, SUM(CASE WHEN provider_status IN (?,?) THEN 1 ELSE 0 END) AS confirmed, SUM(CASE WHEN status IN (?,?) OR provider_status IN (?,?,?) THEN 1 ELSE 0 END) AS issues',['accepted','delivered','read','failed','uncertain','failed','undelivered','canceled'])->groupBy('channel')->orderBy('channel')->get();
        $tenants=(clone $query)->selectRaw('business_id, COUNT(*) AS total, SUM(CASE WHEN status IN (?,?) OR provider_status IN (?,?,?) THEN 1 ELSE 0 END) AS issues',['failed','uncertain','failed','undelivered','canceled'])->groupBy('business_id')->orderByDesc('total')->orderBy('business_id')->paginate(20)->withQueryString();
        $names=Business::withTrashed()->whereIn('id',$tenants->pluck('business_id'))->pluck('name','id');
        $queueHealth=app(NotificationDeliveryQueue::class)->counts($businessId?:null);$health=NotificationHealth::read();$scan=DB::table('authority_notification_scan')->where('id',1)->first();
        $pending=DB::table('authority_notification_events')->where('owner_pending',true)->whereNull('owner_synced_at')->count();$businesses=Business::orderBy('name')->get(['id','name']);
        $estimate=null;if(isset($d['sms_rate'],$d['wa_rate'],$d['currency']))$estimate=(float)($channels->firstWhere('channel','sms')?->accepted??0)*(float)$d['sms_rate']+(float)($channels->firstWhere('channel','whatsapp')?->accepted??0)*(float)$d['wa_rate'];
        return view('authority.admin.platform-settings.notifications.dashboard.index',compact('summary','channels','tenants','names','health','scan','pending','businesses','days','businessId','estimate','d','queueHealth'));
    }
}
