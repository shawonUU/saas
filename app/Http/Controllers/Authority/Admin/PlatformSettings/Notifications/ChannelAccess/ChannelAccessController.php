<?php
namespace App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\ChannelAccess;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Services\Authority\Admin\PlatformSettings\Notifications\ChannelAccess\AuthorityChannelPolicy;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
final class ChannelAccessController extends Controller
{
    public function index(Request $request,AuthorityAccess $access)
    {
        abort_unless(AuthorityChannelPolicy::ready(),503);$d=$request->validate(['q'=>'nullable|string|max:100']);$q=Business::query();
        if(!empty($d['q']))$q->where(fn($q)=>$q->where('name','like','%'.$d['q'].'%')->orWhere('domain','like','%'.$d['q'].'%'));
        $businesses=$q->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();$rules=DB::table('authority_notification_channels')->whereIn('business_id',$businesses->pluck('id'))->pluck('channels','business_id');
        $canUpdate=$access->can($request->user('authority'),'platform-settings','notifications','channel-access','update');$channels=AuthorityChannelPolicy::CHANNELS;
        return view('authority.admin.platform-settings.notifications.channel-access.index',compact('businesses','rules','channels','canUpdate'));
    }
    public function save(Request $request,int $business)
    {
        abort_unless(AuthorityChannelPolicy::ready(),503);Business::findOrFail($business);
        $d=$request->validate(['confirmed'=>'required|accepted','channels'=>'nullable|array|max:6','channels.*'=>['string','distinct',Rule::in(AuthorityChannelPolicy::CHANNELS)]]);
        DB::table('authority_notification_channels')->upsert([['business_id'=>$business,'channels'=>json_encode(AuthorityChannelPolicy::normalize($d['channels']??[]),JSON_THROW_ON_ERROR),'updated_by'=>$request->user('authority')->id,'created_at'=>now(),'updated_at'=>now()]],['business_id'],['channels','updated_by','updated_at']);
        return back()->with('success',t('Business channel access saved.','বিজনেস চ্যানেল অ্যাক্সেস সংরক্ষিত।'));
    }
}
