<?php
namespace Database\Seeders;

use App\Models\AuthorityUser;
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;
use App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu;
use App\Models\Authority\Admin\NavigationManagement\ChildMenus\AuthorityChildMenu;
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityPermission;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityRolePermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AuthorityAdminSeeder extends Seeder
{
    // Separate platform navigation: never change business modules/menus/child_menus.
    private const TREE = [
        ['dashboard','Dashboard','ড্যাশবোর্ড','layout-dashboard',[
            ['overview','Overview','সারাংশ','authority.dashboard',[]]
        ]],
        ['businesses','Businesses','বিজনেস','building-2',[
            ['directory','Business Directory','বিজনেস তালিকা','authority.admin.businesses.directory.index',[]],
            ['categories','Business Categories','বিজনেস ক্যাটাগরি','authority.admin.businesses.categories.index',[]],
            ['subscriptions','Subscriptions','সাবস্ক্রিপশন',null,[
                ['plans','Plans','প্ল্যান','authority.admin.businesses.subscriptions.plans.index'],
                ['assignments','Assignments','বরাদ্দ','authority.admin.businesses.subscriptions.assignments.index'],
                ['payment-methods','Payment Methods','পেমেন্ট পদ্ধতি','authority.admin.businesses.subscriptions.payment-methods.index'],
                ['payments','Subscription Payments','সাবস্ক্রিপশন পেমেন্ট','authority.admin.businesses.subscriptions.payments.index']
            ]],
            ['business-access','Business Access','বিজনেস অ্যাক্সেস',null,[
                ['category-access','Category Access','ক্যাটাগরি অ্যাক্সেস','authority.access.index'],
                ['business-overrides','Business Overrides','বিজনেস ওভাররাইড','authority.admin.businesses.access-control.index']
            ]]
        ]],
        ['business-navigation','Business Navigation','বিজনেস নেভিগেশন','network',[
            ['features','Module / Menu / Child','মডিউল / মেনু / চাইল্ড','authority.features.index',[]],
            ['permissions','Global Permissions','গ্লোবাল পারমিশন','authority.authorization.permissions.index',[]]
        ]],
        ['platform-settings','Authority Settings','অথরিটি সেটিংস','settings',[
            ['navigation','Authority Navigation','অথরিটি নেভিগেশন',null,[
                ['modules','Modules','মডিউল','authority.admin.navigation.modules.index'],
                ['menus','Menus','মেনু','authority.admin.navigation.menus.index'],
                ['child-menus','Child Menus','চাইল্ড মেনু','authority.admin.navigation.child-menus.index']
            ]]
        ]],
        ['authorization','Authorization','অনুমতি','shield-check',[
            ['users','Authority Users','অথরিটি ইউজার','authority.admin.authorization.users.index',[]],
            ['roles','Roles & Access','রোল ও অ্যাক্সেস','authority.admin.authorization.roles.index',[]],
            ['access-control','User Access Control','ইউজার অ্যাক্সেস','authority.admin.authorization.access-control.index',[]],
            ['extra-permissions','Extra Permissions','অতিরিক্ত অনুমতি','authority.admin.authorization.extra-permissions.index',[]]
        ]],
        ['audit','Audit & Security','অডিট ও নিরাপত্তা','scroll-text',[
            ['activity-logs','Activity Logs','অ্যাক্টিভিটি লগ','authority.audit.index',[]]
        ]]
    ];
    public function run(): void
    {
        $email = strtolower(trim((string) config('saas.authority_seed_email', '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('AUTHORITY_SEED_EMAIL must be a valid email address before seeding.');
        }
        // Create only the explicitly configured account if it does not exist.
        // Never change an existing Authority user's password during a re-seed.
        if (!AuthorityUser::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->call(AuthorityUserSeeder::class);
        }
        DB::transaction(function () use ($email) {
            $role = AuthorityRole::withTrashed()->firstOrCreate(['name'=>'Admin'], ['is_system'=>true,'is_active'=>true,'approval_status'=>'Approved']);
            $role->update(['is_system'=>true,'is_active'=>true,'approval_status'=>'Approved','deleted_at'=>null]);
            foreach (self::TREE as $mi=>$entry) {
                [$slug,$name,$bn,$icon,$menus] = $entry;
                $module = AuthorityModule::withTrashed()->firstOrCreate(['slug'=>$slug],['name'=>$name,'name_bn'=>$bn,'icon'=>$icon,'sort_order'=>$mi*10,'approval_status'=>'Approved']);
                $module->update(['name'=>$name,'name_bn'=>$bn,'icon'=>$icon,'is_active'=>true,'approval_status'=>'Approved','deleted_at'=>null]);
                $this->grant($role,'module',$module->id);
                foreach ($menus as $mj=>$item) {
                    [$mSlug,$mName,$mBn,$route,$children]=$item;
                    $menu=AuthorityMenu::withTrashed()->firstOrCreate(['module_id'=>$module->id,'slug'=>$mSlug],['name'=>$mName,'name_bn'=>$mBn,'route_name'=>$route,'sort_order'=>$mj*10,'approval_status'=>'Approved']);
                    $menu->update(['name'=>$mName,'name_bn'=>$mBn,'route_name'=>$route,'is_active'=>true,'approval_status'=>'Approved','deleted_at'=>null]);
                    $this->grant($role,'menu',$menu->id);
                    foreach ($children as $ck=>$childEntry) {
                        [$cSlug,$cName,$cBn,$cRoute]=$childEntry;
                        $child=AuthorityChildMenu::withTrashed()->firstOrCreate(['menu_id'=>$menu->id,'slug'=>$cSlug],['name'=>$cName,'name_bn'=>$cBn,'route_name'=>$cRoute,'sort_order'=>$ck*10,'approval_status'=>'Approved']);
                        $child->update(['name'=>$cName,'name_bn'=>$cBn,'route_name'=>$cRoute,'is_active'=>true,'approval_status'=>'Approved','deleted_at'=>null]);
                        $this->grant($role,'child',$child->id);
                    }
                }
            }
            foreach ([
                'business.approve'=>['Approve business','বিজনেস অনুমোদন'],
                'business.suspend'=>['Suspend business','বিজনেস বন্ধ'],
                'subscription.assign'=>['Assign subscriptions','সাবস্ক্রিপশন বরাদ্দ'],
                'subscription.payment.manage'=>['Review subscription payments','সাবস্ক্রিপশন পেমেন্ট যাচাই'],
                'subscription.payment-method.manage'=>['Manage subscription payment methods','সাবস্ক্রিপশন পেমেন্ট পদ্ধতি পরিচালনা'],
                'business.access.override'=>['Override business access','বিজনেস অ্যাক্সেস ওভাররাইড'],
                'authority.user.manage'=>['Manage authority users','অথরিটি ইউজার পরিচালনা'],
                'authority.access.manage'=>['Manage authority access','অথরিটি অ্যাক্সেস পরিচালনা']
            ] as $key=>$label) {
                AuthorityPermission::withTrashed()->updateOrCreate(['key'=>$key],[
                    'name'=>$label[0],'name_bn'=>$label[1],'is_active'=>true,'approval_status'=>'Approved','deleted_at'=>null]);
            }
            foreach (AuthorityPermission::where('is_active',true)->get() as $permission) {
                AuthorityRolePermission::withTrashed()->updateOrCreate(['role_id'=>$role->id,'permission_id'=>$permission->id],[
                    'is_active'=>true,'approval_status'=>'Approved','deleted_at'=>null
                ]);
            }
            // Explicit seed identity receives full Authority access; no other user is promoted.
            $admin = AuthorityUser::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            if (!$admin || !$admin->is_active || $admin->approval_status !== 'Approved') {
                throw new \RuntimeException('Configured Authority admin must exist and be Active / Approved.');
            }
            $admin->forceFill(['role_id' => $role->id, 'is_super_admin' => true])->save();
        });
    }
    private function grant(AuthorityRole $role,string $type,int $id): void
    {
        AuthorityRoleAccess::withTrashed()->updateOrCreate(['role_id'=>$role->id,'scope_type'=>$type,'scope_id'=>$id],[
            'can_view'=>true,'can_create'=>true,'can_update'=>true,'can_delete'=>true,
            'is_active'=>true,'approval_status'=>'Approved','deleted_at'=>null
        ]);
    }
}
