<?php
namespace App\Http\Controllers\Authority\Admin\Authorization\ExtraPermissions;
use App\Http\Controllers\Controller;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityPermission;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityRolePermission;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityUserPermission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class ExtraPermissionController extends Controller
{
    public function index(Request $request)
    {
        $query=AuthorityPermission::query()->orderBy('name');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'name'=>['textAny',['name','key','name_bn']],
            'status'=>['bool','is_active']
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'Permission'],'key'=>['label'=>'Key'],
            'is_active'=>['label'=>'Active']
        ],'Authority Extra Permissions'))return $response;
        return view('authority.admin.authorization.extra-permissions.index',[
            'records'=>$query->paginate($list->perPage($request,20))->withQueryString()
        ]);
    }
    private function payload(Request $request, ?AuthorityPermission $permission=null): array
    {
        return $request->validate([
            'name'=>['required','string','max:150'], 'name_bn'=>['nullable','string','max:150'],
            'key'=>['required','regex:/^[a-z][a-z0-9._-]*$/','max:150',Rule::unique('authority_permissions','key')->ignore($permission?->id)],
            'description'=>['nullable','string','max:2000'], 'is_active'=>['required','boolean']
        ]);
    }
    public function store(Request $request)
    {
        AuthorityPermission::create($this->payload($request)+['approval_status'=>'Approved']);
        return back()->with('success',t('Extra permission created.','অতিরিক্ত অনুমতি তৈরি হয়েছে।'));
    }
    public function update(Request $request,int $record)
    {
        $item=AuthorityPermission::findOrFail($record);
        $data=$this->payload($request,$item);
        if ($item->key!==$data['key'] && (AuthorityRolePermission::where('permission_id',$item->id)->exists()
            || AuthorityUserPermission::where('permission_id',$item->id)->exists())) {
            return back()->withErrors(['key'=>t('Remove assignments before changing the permission key.','আগে পারমিশন গ্রান্ট সরান।')]);
        }
        $item->update($data);
        return back()->with('success',t('Updated.','আপডেট হয়েছে।'));
    }
    public function destroy(int $record)
    {
        $item=AuthorityPermission::findOrFail($record);
        if (AuthorityRolePermission::where('permission_id',$item->id)->exists()
            || AuthorityUserPermission::where('permission_id',$item->id)->exists()) {
            return back()->withErrors(['permission'=>t('Permission is in use. Disable it instead.','পারমিশন ব্যবহৃত হচ্ছে; নিষ্ক্রিয় করুন।')]);
        }
        $item->update(['is_active'=>false]);
        return back()->with('success',t('Permission disabled.','পারমিশন বন্ধ হয়েছে।'));
    }
}
