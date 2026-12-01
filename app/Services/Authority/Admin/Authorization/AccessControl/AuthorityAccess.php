<?php
namespace App\Services\Authority\Admin\Authorization\AccessControl;

use App\Models\AuthorityUser;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityUserAccess;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityPermission;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityRolePermission;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityUserPermission;
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;
use Illuminate\Support\Collection;

class AuthorityAccess
{
    private ?Collection $tree = null;
    private array $roleGrants = [];
    private array $userGrants = [];
    private array $extraRole = [];
    private array $extraUser = [];

    public function tree(): Collection
    {
        return $this->tree ??= AuthorityModule::query()->with('menus.children')
            ->where('is_active', true)->where('approval_status','Approved')
            ->orderBy('sort_order')->get();
    }
    public function isSuper(?AuthorityUser $user): bool
    {
        return $user && $user->is_active && $user->approval_status === 'Approved' && (bool) $user->is_super_admin;
    }
    private function scope(AuthorityUser $user, string $type, int $id, string $action): bool
    {
        if ($this->isSuper($user)) return true;
        if (!$user->is_active || $user->approval_status !== 'Approved') return false;
        $role = $user->role;
        if (!$role || !$role->is_active || $role->approval_status !== 'Approved') return false;
        if (!isset($this->roleGrants[$role->id])) {
            $this->roleGrants[$role->id] = AuthorityRoleAccess::where('role_id',$role->id)->where('is_active',true)
                ->get()->keyBy(fn ($row) => $row->scope_type.':'.$row->scope_id);
        }
        if (!isset($this->userGrants[$user->id])) {
            $this->userGrants[$user->id] = AuthorityUserAccess::where('authority_user_id',$user->id)
                ->where('is_active',true)->get()->keyBy(fn ($row) => $row->scope_type.':'.$row->scope_id);
        }
        $key = $type.':'.$id;
        $roleAllowed = (bool) ($this->roleGrants[$role->id]->get($key)?->{'can_'.$action} ?? false);
        $value = $this->userGrants[$user->id]->get($key)?->{'can_'.$action};
        return $value === null ? $roleAllowed : (bool) $value;
    }
    public function can(?AuthorityUser $user, string $moduleSlug, string $menuSlug, ?string $childSlug = null, string $action = 'view'): bool
    {
        if (!$user || !in_array($action,['view','create','update','delete'],true)) return false;
        if ($this->isSuper($user)) return true;
        $module = $this->tree()->firstWhere('slug',$moduleSlug);
        if (!$module || !$module->is_active || $module->approval_status !== 'Approved') return false;
        $menu = $module->menus->first(fn($entry) => $entry->slug === $menuSlug && $entry->is_active && $entry->approval_status === 'Approved');
        if (!$menu) return false;
        if (!$this->scope($user,'module',$module->id,'view') || !$this->scope($user,'menu',$menu->id,'view')) return false;
        if ($childSlug !== null) {
            $child = $menu->children->first(fn($entry) => $entry->slug === $childSlug && $entry->is_active && $entry->approval_status === 'Approved');
            if (!$child || !$this->scope($user,'child',$child->id,'view')) return false;
            return $action === 'view' || $this->scope($user,'child',$child->id,$action);
        }
        return $action === 'view' || $this->scope($user,'menu',$menu->id,$action);
    }
    public function canScope(?AuthorityUser $user, string $type, int $id, string $action = 'view'): bool
    {
        if (!$user) return false;
        if ($this->isSuper($user)) return true;
        foreach ($this->tree() as $module) {
            if ($type==='module' && (int)$module->id===$id) return $this->scope($user,'module',$id,$action);
            foreach ($module->menus as $menu) {
                if ($type==='menu' && (int)$menu->id===$id) {
                    return $this->scope($user,'module',$module->id,'view') && $this->scope($user,'menu',$id,$action);
                }
                foreach ($menu->children as $child) {
                    if ($type==='child' && (int)$child->id===$id) {
                        return $this->scope($user,'module',$module->id,'view')
                            && $this->scope($user,'menu',$menu->id,'view') && $this->scope($user,'child',$id,$action);
                    }
                }
            }
        }
        return false;
    }
    public function extra(?AuthorityUser $user, string $key): bool
    {
        if (!$user) return false;
        if ($this->isSuper($user)) return true;
        $role = $user->role;
        if (!$role || !$role->is_active || $role->approval_status !== 'Approved') return false;
        $permission = AuthorityPermission::where('key',$key)->where('is_active',true)->where('approval_status','Approved')->first();
        if (!$permission) return false;
        if (!isset($this->extraRole[$role->id])) {
            $this->extraRole[$role->id] = AuthorityRolePermission::where('role_id',$role->id)->where('is_active',true)->pluck('permission_id')->all();
        }
        if (!isset($this->extraUser[$user->id])) {
            $this->extraUser[$user->id] = AuthorityUserPermission::where('authority_user_id',$user->id)->where('is_active',true)->pluck('allowed','permission_id')->all();
        }
        return array_key_exists($permission->id,$this->extraUser[$user->id])
            ? (bool) $this->extraUser[$user->id][$permission->id]
            : in_array($permission->id,$this->extraRole[$role->id]);
    }
}
