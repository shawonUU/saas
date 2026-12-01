<?php
namespace App\Http\Controllers\Authority\Admin\Authorization\Roles;
use App\Http\Controllers\Controller;
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityPermission;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityRolePermission;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        $query=AuthorityRole::withCount('users')->orderBy('is_system','desc')->orderBy('name');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'name'=>['text','name'],
            'users'=>['count','users'],'status'=>['bool','is_active']
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'Role'],'users_count'=>['label'=>'Users'],
            'is_active'=>['label'=>'Active']
        ],'Authority Roles'))return $response;
        return view('authority.admin.authorization.roles.index',[
            'records'=>$query->paginate($list->perPage($request))->withQueryString()
        ]);
    }
    public function store(Request $request)
    {
        $data=$request->validate(['name'=>['required','string','max:100',Rule::unique('authority_roles','name')], 'is_active'=>['required','boolean']]);
        if (strtolower(trim($data['name']))==='admin') return back()->withErrors(['name'=>t('Admin is reserved.','Admin সংরক্ষিত।')]);
        AuthorityRole::create($data+['is_system'=>false,'approval_status'=>'Approved']);
        return back()->with('success',t('Role created.','রোল তৈরি হয়েছে।'));
    }
    public function update(Request $request, int $record)
    {
        $role=$this->editable($record);
        $data=$request->validate(['name'=>['required','string','max:100',Rule::unique('authority_roles','name')->ignore($role->id)], 'is_active'=>['required','boolean']]);
        $role->update($data);
        return back()->with('success',t('Role updated.','রোল আপডেট হয়েছে।'));
    }
    public function destroy(int $record)
    {
        $role=$this->editable($record);
        if ($role->users()->exists()) return back()->withErrors(['role'=>t('Move assigned users to another role first.','আগে ইউজারদের অন্য রোলে সরান।')]);
        $role->update(['is_active'=>false]);
        return back()->with('success',t('Role disabled.','রোল নিষ্ক্রিয় হয়েছে।'));
    }
    private function editable(int $id): AuthorityRole
    {
        $role=AuthorityRole::findOrFail($id);
        abort_if($role->is_system,403);
        return $role;
    }
    public function access(int $record, AuthorityAccess $access)
    {
        $role=AuthorityRole::findOrFail($record);
        return view('authority.admin.authorization.roles.access',[
            'role'=>$role, 'tree'=>$access->tree(),
            'grants'=>AuthorityRoleAccess::where('role_id',$role->id)->get()->keyBy(fn($r)=>$r->scope_type.':'.$r->scope_id),
            'extras'=>AuthorityPermission::where('is_active',true)->orderBy('name')->get(),
            'extraIds'=>AuthorityRolePermission::where('role_id',$role->id)->pluck('permission_id')->all(),
        ]);
    }
    public function saveAccess(Request $request, int $record, AuthorityAccess $access)
    {
        // Access grants must never exceed the grantor. Only a verified Super Admin can change them.
        abort_unless($access->isSuper(Auth::guard('authority')->user()),403);
        $role=$this->editable($record);
        $request->validate(['grants'=>['nullable','array'],'grants.*'=>['array'], 'extras'=>['nullable','array'],'extras.*'=>['integer']]);
        $scope=[];
        foreach ($access->tree() as $module) {
            $scope['module'][$module->id]=true;
            foreach ($module->menus as $menu) {
                $scope['menu'][$menu->id]=true;
                foreach ($menu->children as $child) $scope['child'][$child->id]=true;
            }
        }
        $given=$request->input('grants',[]);
        foreach ($given as $type=>$rows) {
            abort_unless(in_array($type,['module','menu','child'],true) && is_array($rows),422);
            foreach ($rows as $id=>$flags) {
                abort_unless(isset($scope[$type][(int)$id]) && is_array($flags),422);
                foreach ($flags as $name=>$value) abort_unless(in_array($name,['view','create','update','delete'],true) && (string)$value==='1',422);
            }
        }
        $extraIds=array_map('intval',$request->input('extras',[]));
        abort_unless(count($extraIds)===count(array_unique($extraIds)) && AuthorityPermission::where('is_active',true)->whereIn('id',$extraIds)->count()===count($extraIds),422);
        DB::transaction(function () use ($role,$scope,$given,$extraIds) {
            AuthorityRoleAccess::where('role_id',$role->id)->forceDelete();
            foreach ($scope as $type=>$ids) foreach (array_keys($ids) as $id) {
                $row=$given[$type][$id] ?? [];
                $flags=[];
                foreach (['view','create','update','delete'] as $action) $flags['can_'.$action]=isset($row[$action]);
                // A record cannot have write rights without View at that level.
                if (!$flags['can_view']) $flags=['can_view'=>false,'can_create'=>false,'can_update'=>false,'can_delete'=>false];
                if (!in_array(true,$flags,true)) continue;
                AuthorityRoleAccess::create(['role_id'=>$role->id,'scope_type'=>$type,'scope_id'=>$id]+$flags+['approval_status'=>'Approved']);
            }
            AuthorityRolePermission::where('role_id',$role->id)->forceDelete();
            foreach ($extraIds as $id) AuthorityRolePermission::create(['role_id'=>$role->id,'permission_id'=>$id,'approval_status'=>'Approved']);
        });
        return back()->with('success',t('Role permissions saved.','রোল পারমিশন সংরক্ষিত।'));
    }
}
