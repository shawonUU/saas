<?php
namespace App\Services\Authority\Admin\Settings\NavigationManagement;

use App\Models\AuthorityUser;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

class AuthorityNavigation
{
    public function __construct(private AuthorityAccess $access) {}
    public function forUser(AuthorityUser $user): Collection
    {
        return $this->access->tree()->filter(function ($module) use ($user) {
            $menus = $module->menus->filter(function ($menu) use ($module,$user) {
                if (!$menu->is_active || $menu->approval_status !== 'Approved') return false;
                if ($menu->children->isNotEmpty()) {
                    $children = $menu->children->filter(fn($child) => $child->is_active && $child->approval_status === 'Approved'
                        && $this->access->can($user,$module->slug,$menu->slug,$child->slug)
                        && $child->route_name && Route::has($child->route_name))->values();
                    $menu->setRelation('children',$children);
                    return $children->isNotEmpty();
                }
                return $this->access->can($user,$module->slug,$menu->slug)
                    && $menu->route_name && Route::has($menu->route_name);
            })->values();
            $module->setRelation('menus',$menus);
            return $menus->isNotEmpty();
        })->values();
    }
    public function landing(AuthorityUser $user): string
    {
        foreach ($this->forUser($user) as $module) foreach ($module->menus as $menu) {
            $route = $menu->children->isNotEmpty() ? $menu->children->first()->route_name : $menu->route_name;
            if ($route && Route::has($route)) return route($route);
        }
        return route('authority.admin.no-access');
    }
}
