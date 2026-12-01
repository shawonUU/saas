<?php
namespace App\Http\Controllers\Authority\Admin\Authorization\Users;
use App\Http\Controllers\Controller;
use App\Models\AuthorityUser;
use App\Models\User;
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = AuthorityUser::with('role')->orderBy('id');
        $list = app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query, $request, [
            'id'=>['number','id'], 'user'=>['textAny',['name','email']],
            'role'=>['relation','role','name'], 'status'=>['bool','is_active']
        ]);
        if ($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'Name'],'email'=>['label'=>'Email'],
            'role.name'=>['label'=>'Role'],'is_active'=>['label'=>'Active']
        ],'Authority Users')) return $response;
        return view('authority.admin.authorization.users.index',[
            'records'=>$query->paginate($list->perPage($request))->withQueryString(),
            'roles'=>AuthorityRole::where('is_active',true)->orderBy('name')->get()
        ]);
    }
    public function store(Request $request, \App\Services\Authority\Admin\Authorization\Roles\RoleDelegation $delegation)
    {
        $data=$request->validate([
            'name'=>['required','string','max:150'], 'email'=>['required','email','max:255',Rule::unique('authority_users','email'),Rule::unique('users','email')],
            'role_id'=>['required','integer',Rule::exists('authority_roles','id')->where('is_active',true)->whereNull('deleted_at')],
            'password'=>['required','string','min:10','confirmed'], 'is_active'=>['required','boolean'],
        ]);
        abort_unless($delegation->canAssign(Auth::guard('authority')->user(),AuthorityRole::findOrFail($data['role_id'])),403);
        $data['email']=strtolower(trim($data['email']));
        DB::transaction(function () use ($data) {
            $global=User::create(['name'=>$data['name'],'email'=>$data['email'],'approval_status'=>'Approved','is_active'=>true]);
            AuthorityUser::create(['user_id'=>$global->id, 'name'=>$data['name'],'email'=>$data['email'],
                'role_id'=>$data['role_id'],'password'=>$data['password'], 'is_active'=>(bool)$data['is_active'],
                'is_super_admin'=>false,'approval_status'=>'Approved','email_verified_at'=>null]);
        });
        return back()->with('success',t('Authority user created.','অথরিটি ইউজার তৈরি হয়েছে।'));
    }
    public function update( Request $request, int $record, \App\Services\Authority\Admin\Authorization\Roles\RoleDelegation $delegation) {
        $actor = Auth::guard('authority')->user();

        abort_unless($actor, 401);

        $user = AuthorityUser::with('role')->findOrFail($record);

        $isSelf = (int) $user->id === (int) $actor->id;

        abort_if(
            $user->is_super_admin,
            403,
            'Super Admin account cannot be modified here.'
        );

        abort_if(
            $isSelf,
            403,
            'Use your profile settings to update your own account.'
        );

        $isSuperAdmin = app(
            \App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess::class
        )->isSuper($actor);

        if (!$isSuperAdmin) {
            abort_unless(
                $user->role &&
                $delegation->canAssign($actor, $user->role),
                403,
                'You cannot manage this user role.'
            );
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'role_id' => [
                'required',
                'integer',
                Rule::exists('authority_roles', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'password' => ['nullable', 'string', 'min:10', 'confirmed'],
            'is_active' => ['required', 'boolean'],
        ]);

        $newRole = AuthorityRole::findOrFail($data['role_id']);

        abort_unless(
            $delegation->canAssign($actor, $newRole),
            403,
            'You cannot assign this role.'
        );

        if (empty($data['password'])) {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data) {
            $user->update($data);

            if ($user->user_id) {
                User::whereKey($user->user_id)->update([
                    'name' => $data['name'],
                ]);
            }
        });

        return back()->with(
            'success',
            t(
                'Authority user updated successfully.',
                'অথরিটি ইউজার সফলভাবে আপডেট হয়েছে।'
            )
        );
    }
    public function destroy(int $record, \App\Services\Authority\Admin\Authorization\Roles\RoleDelegation $delegation)
    {
        $user=AuthorityUser::findOrFail($record);
        abort_if($user->is_super_admin || (int)$user->id===(int)Auth::guard('authority')->id(),403);
        abort_unless($user->role && $delegation->canAssign(Auth::guard('authority')->user(),$user->role),403);
        $user->update(['is_active'=>false]);
        return back()->with('success',t('Authority user deactivated.','অথরিটি ইউজার নিষ্ক্রিয় হয়েছে।'));
    }
}
