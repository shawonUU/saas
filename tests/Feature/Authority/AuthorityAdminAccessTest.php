<?php
namespace Tests\Feature\Authority;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\AuthorityUser;
use App\Models\User;
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityUserAccess;
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;
use App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu;
use App\Models\Authority\Admin\NavigationManagement\ChildMenus\AuthorityChildMenu;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;

class AuthorityAdminAccessTest extends TestCase
{
    use RefreshDatabase;
    private function staff(bool $super=false): AuthorityUser
    {
        $role=AuthorityRole::create(['name'=>'Staff','is_active'=>true,'approval_status'=>'Approved']);
        $global=User::create(['name'=>'Staff','email'=>'staff@example.test','is_active'=>true,'approval_status'=>'Approved']);
        return AuthorityUser::create(['user_id'=>$global->id,'name'=>'Staff','email'=>'staff@example.test','password'=>'password1234',
            'role_id'=>$role->id,'is_super_admin'=>$super,'is_active'=>true,'approval_status'=>'Approved']);
    }
    private function nav(): array
    {
        $module=AuthorityModule::create(['name'=>'Businesses','slug'=>'businesses','is_active'=>true,'approval_status'=>'Approved']);
        $menu=AuthorityMenu::create(['module_id'=>$module->id,'name'=>'Subscriptions','slug'=>'subscriptions','is_active'=>true,'approval_status'=>'Approved']);
        $child=AuthorityChildMenu::create(['menu_id'=>$menu->id,'name'=>'Plans','slug'=>'plans','route_name'=>'authority.admin.businesses.subscriptions.plans.index','is_active'=>true,'approval_status'=>'Approved']);
        return [$module,$menu,$child];
    }
    private function grant($role,string $type,int $id,bool $view=true): void
    {
        AuthorityRoleAccess::create(['role_id'=>$role->id,'scope_type'=>$type,'scope_id'=>$id,'can_view'=>$view,'is_active'=>true,'approval_status'=>'Approved']);
    }
    public function test_staff_cannot_view_child_when_parent_denied(): void
    {
        [$module,$menu,$child]=$this->nav(); $user=$this->staff();
        $this->grant($user->role,'child',$child->id);
        $this->assertFalse(app(AuthorityAccess::class)->can($user,'businesses','subscriptions','plans'));
        $this->grant($user->role,'module',$module->id);
        $this->grant($user->role,'menu',$menu->id);
        $this->assertTrue(app(AuthorityAccess::class)->can($user,'businesses','subscriptions','plans'));
    }
    public function test_user_deny_overrides_role_grant(): void
    {
        [$module,$menu,$child]=$this->nav(); $user=$this->staff();
        foreach ([['module',$module],['menu',$menu],['child',$child]] as [$type,$node]) $this->grant($user->role,$type,$node->id);
        AuthorityUserAccess::create(['authority_user_id'=>$user->id,'scope_type'=>'child','scope_id'=>$child->id,
            'can_view'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        $this->assertFalse(app(AuthorityAccess::class)->can($user,'businesses','subscriptions','plans'));
    }
    public function test_super_admin_has_full_authority_access(): void
    {
        $user=$this->staff(true);
        $this->assertTrue(app(AuthorityAccess::class)->can($user,'businesses','subscriptions','plans','delete'));
    }
    public function test_business_navigation_table_is_not_reused(): void
    {
        $before=AuthorityModule::count();
        $this->nav();
        $this->assertDatabaseCount('authority_modules',$before+1);
        $this->assertDatabaseCount('modules',0);
    }
}
