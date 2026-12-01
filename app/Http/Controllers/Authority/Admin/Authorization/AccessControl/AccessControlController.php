<?php
namespace App\Http\Controllers\Authority\Admin\Authorization\AccessControl;
use App\Http\Controllers\Controller;
use App\Models\AuthorityUser;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityUserAccess;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityPermission;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityUserPermission;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AccessControlController extends Controller
{
    public function index(Request $request)
    {
        $query=AuthorityUser::with('role')->orderBy('name');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'user'=>['textAny',['name','email']],
            'role'=>['relation','role','name'],'status'=>['bool','is_active']
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'User'],'email'=>['label'=>'Email'],
            'role.name'=>['label'=>'Role'],'is_active'=>['label'=>'Active']
        ],'Authority User Access'))return $response;
        return view('authority.admin.authorization.access-control.index',[
            'users'=>$query->paginate($list->perPage($request,20))->withQueryString()
        ]);
    }
    public function show(int $record, AuthorityAccess $access)
    {
        $user=AuthorityUser::with('role')->findOrFail($record);
        abort_if($user->is_super_admin,403);
        return view('authority.admin.authorization.access-control.edit',[
            'user'=>$user, 'tree'=>$access->tree(),
            'grants'=>AuthorityUserAccess::where('authority_user_id',$user->id)->get()->keyBy(fn($r)=>$r->scope_type.':'.$r->scope_id),
            'extras'=>AuthorityPermission::where('is_active',true)->orderBy('name')->get(),
            'extraGrants'=>AuthorityUserPermission::where('authority_user_id',$user->id)->pluck('allowed','permission_id')->all(),
        ]);
    }
    public function update(Request $request, int $record, AuthorityAccess $access)
    {
        abort_unless($access->isSuper(Auth::guard('authority')->user()),403);
        $user=AuthorityUser::findOrFail($record);
        abort_if($user->is_super_admin,403);
        $request->validate(['grants'=>['nullable','array'], 'grants.*'=>['array'], 'extra'=>['nullable','array']]);
        $scope=[];
        foreach ($access->tree() as $module) {
            $scope['module'][$module->id]=true;
            foreach ($module->menus as $menu) {
                $scope['menu'][$menu->id]=true;
                foreach ($menu->children as $child) $scope['child'][$child->id]=true;
            }
        }
        $input=$request->input('grants',[]);
        foreach ($input as $type=>$rows) {
            abort_unless(isset($scope[$type]) && is_array($rows),422);
            foreach ($rows as $id=>$flags) {
                abort_unless(isset($scope[$type][(int)$id]) && is_array($flags),422);
                foreach ($flags as $name=>$state) abort_unless(in_array($name,['view','create','update','delete'],true) && in_array((string)$state,['inherit','allow','deny'],true),422);
            }
        }
        $extra=$request->input('extra',[]);
        abort_unless(is_array($extra),422);
        foreach ($extra as $id=>$state) abort_unless(ctype_digit((string)$id) && in_array((string)$state,['inherit','allow','deny'],true)
            && AuthorityPermission::whereKey($id)->where('is_active',true)->exists(),422);
        DB::transaction(function () use ($user,$scope,$input,$extra) {
            AuthorityUserAccess::where('authority_user_id',$user->id)->forceDelete();
            foreach ($scope as $type=>$ids) foreach (array_keys($ids) as $id) {
                $flags=$input[$type][$id] ?? []; $data=[];
                foreach (['view','create','update','delete'] as $action) {
                    $state=$flags[$action]??'inherit';
                    $data['can_'.$action]=$state==='inherit' ? null : ($state==='allow' ? 1 : 0);
                }
                if (count(array_filter($data,fn($v)=>$v!==null))===0) continue;
                AuthorityUserAccess::create(['authority_user_id'=>$user->id,'scope_type'=>$type,'scope_id'=>$id]+$data+['approval_status'=>'Approved']);
            }
            AuthorityUserPermission::where('authority_user_id',$user->id)->forceDelete();
            foreach ($extra as $id=>$state) if ($state!=='inherit') AuthorityUserPermission::create([
                'authority_user_id'=>$user->id,'permission_id'=>(int)$id,'allowed'=>$state==='allow','approval_status'=>'Approved']);
        });
        return back()->with('success',t('User access updated.','ইউজার অ্যাক্সেস আপডেট হয়েছে।'));
    }
}
