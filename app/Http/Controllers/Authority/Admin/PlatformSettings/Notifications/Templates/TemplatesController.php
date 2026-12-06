<?php
namespace App\Http\Controllers\Authority\Admin\PlatformSettings\Notifications\Templates;
use App\Http\Controllers\Controller;
use App\Services\Authority\Admin\PlatformSettings\Notifications\Templates\PlatformTemplates;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\Rule;
final class TemplatesController extends Controller
{
    public function index(Request $request,AuthorityAccess $access)
    {
        abort_unless(Schema::hasTable('authority_notification_templates'),503);$templates=[];foreach(PlatformTemplates::DEFAULTS as $kind=>$default)$templates[$kind]=PlatformTemplates::get($kind);
        $canUpdate=$access->can($request->user('authority'),'platform-settings','notifications','templates','update');return view('authority.admin.platform-settings.notifications.templates.index',compact('templates','canUpdate'));
    }
    public function save(Request $request)
    {
        abort_unless(Schema::hasTable('authority_notification_templates'),503);$d=$request->validate(['kind'=>['required',Rule::in(array_keys(PlatformTemplates::DEFAULTS))],'title'=>'required|string|max:110','title_bn'=>'required|string|max:110','message'=>'required|string|max:250','message_bn'=>'required|string|max:250']);
        DB::table('authority_notification_templates')->upsert([$d+['updated_by'=>$request->user('authority')->id,'created_at'=>now(),'updated_at'=>now()]],['kind'],['title','title_bn','message','message_bn','updated_by','updated_at']);return back()->with('success',t('Template saved for future events.','ভবিষ্যৎ ইভেন্টের জন্য টেমপ্লেট সংরক্ষিত।'));
    }
}
