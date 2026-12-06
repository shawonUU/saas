<?php
namespace App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\Inbox;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Authority\Admin\PlatformSettings\Notifications\Inbox\PlatformNoticeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class InboxController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(PlatformNoticeService::ready(),503);$id=(int)$request->user('authority')->id;
        $d=$request->validate(['business'=>'nullable|integer|min:1','status'=>'nullable|in:all,unread','kind'=>'nullable|in:business,subscription,announcement']);
        $q=DB::table('authority_notification_events as e')->leftJoin('authority_notification_reads as r',fn($j)=>$j->on('r.event_id','=','e.id')->where('r.authority_user_id',$id));
        if(!empty($d['business']))$q->where('e.business_id',$d['business']);
        if(!empty($d['kind']))$q->where('e.kind','like',$d['kind']==='announcement'?'announcement':$d['kind'].'.%');
        $unread=(clone $q)->whereNull('r.read_at')->count();if(($d['status']??'all')==='unread')$q->whereNull('r.read_at');
        $records=$q->orderByDesc('e.id')->select('e.*','r.read_at')->paginate(30)->withQueryString();
        $names=Business::withTrashed()->whereIn('id',$records->pluck('business_id'))->pluck('name','id');$businesses=Business::orderBy('name')->get(['id','name']);
        return view('authority.admin.platform-settings.notifications.inbox.index',compact('records','unread','names','businesses','d'));
    }
    public function count(Request $request)
    {
        if(!PlatformNoticeService::ready())return response()->json(['unread'=>0]);$id=(int)$request->user('authority')->id;
        $count=DB::table('authority_notification_events as e')->whereNotExists(fn($q)=>$q->selectRaw('1')->from('authority_notification_reads as r')->whereColumn('r.event_id','e.id')->where('r.authority_user_id',$id))->orderByDesc('e.id')->limit(100)->pluck('e.id')->count();
        return response()->json(['unread'=>$count]);
    }
    public function read(Request $request,int $event)
    {
        abort_unless(PlatformNoticeService::ready(),503);abort_unless(DB::table('authority_notification_events')->where('id',$event)->exists(),404);
        DB::table('authority_notification_reads')->insertOrIgnore(['authority_user_id'=>(int)$request->user('authority')->id,'event_id'=>$event,'read_at'=>now()]);return back();
    }
}
