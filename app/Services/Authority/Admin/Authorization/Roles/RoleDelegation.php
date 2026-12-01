<?php
namespace App\Services\Authority\Admin\Authorization\Roles;
use App\Models\AuthorityUser;
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityPermission;
use App\Models\Authority\Admin\Authorization\ExtraPermissions\AuthorityRolePermission;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;

class RoleDelegation
{
    public function __construct(private AuthorityAccess $access) {}
    public function canAssign(?AuthorityUser $actor, AuthorityRole $role): bool
    {
        if (!$actor) return false;
        if ($this->access->isSuper($actor)) return true;
        if ($role->is_system || !$role->is_active || $role->approval_status !== 'Approved') return false;
        foreach (AuthorityRoleAccess::where('role_id',$role->id)->where('is_active',true)->get() as $grant) {
            foreach (['view','create','update','delete'] as $action) {
                if ($grant->{'can_'.$action} && !$this->access->canScope($actor,$grant->scope_type,(int)$grant->scope_id,$action)) return false;
            }
        }
        $ids=AuthorityRolePermission::where('role_id',$role->id)->where('is_active',true)->pluck('permission_id')->all();
        foreach (AuthorityPermission::whereIn('id',$ids)->get() as $permission) {
            if (!$this->access->extra($actor,$permission->key)) return false;
        }
        return true;
    }
}
