<?php
namespace App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\Announcements;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Authority\Admin\PlatformSettings\Notifications\Announcements\AnnouncementService;
use App\Services\Authority\Admin\PlatformSettings\Notifications\Inbox\PlatformNoticeService;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;
final class AnnouncementsController extends Controller
{
    public function index(Request $request,AuthorityAccess $access)
    {
        abort_unless(PlatformNoticeService::ready()&&Schema::hasTable('authority_notification_campaigns'),503);
        $records=DB::table('authority_notification_campaigns')->orderByDesc('id')->paginate(20)->withQueryString();
        $counts=DB::table('authority_notification_events')->whereIn('campaign_id',$records->pluck('id'))->selectRaw('campaign_id, owner_result, COUNT(*) AS total')->groupBy('campaign_id','owner_result')->get()->groupBy('campaign_id');
        $businesses=Business::where('is_active',true)->where('approval_status','Approved')->orderBy('name')->get(['id','name','domain']);$canCreate=$access->can($request->user('authority'),'platform-settings','notifications','announcements','create');$requestKey=(string)Str::uuid();
        return view('authority.admin.platform-settings.notifications.announcements.index',compact('records','counts','businesses','canCreate','requestKey'));
    }
    public function store(Request $request,AnnouncementService $service)
    {
        abort_unless(PlatformNoticeService::ready()&&Schema::hasTable('authority_notification_campaigns'),503);
        $d=$request->validate(['request_key'=>'required|uuid','scope'=>'required|in:selected,all','business_ids'=>'required_if:scope,selected|nullable|array|min:1|max:500','business_ids.*'=>'integer|min:1|distinct','title'=>'required|string|max:110','title_bn'=>'required|string|max:110','message'=>'required|string|max:250','message_bn'=>'required|string|max:250','priority'=>'required|integer|min:0|max:2','confirmed'=>'required|accepted']);
        $service->create($d,(int)$request->user('authority')->id);return back()->with('success',t('Announcement queued for eligible business owners.','যোগ্য বিজনেস মালিকদের জন্য ঘোষণা কিউতে যুক্ত হয়েছে।'));
    }
}
