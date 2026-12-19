<?php
namespace App\Services\Public\Business\Admin\Settings\NavigationManagement;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Presentation tree only. Never use it instead of Access::check or BranchRoutePolicy. */
final class SidebarNavigation
{
    public function forRequest(Request $request, ?BusinessUser $actor): Collection
    {
        $business=$request->attributes->get('current_business');
        if(!$business instanceof Business || !$actor || (int)$actor->business_id!==(int)$business->id)return collect();
        $tree = app(BusinessNavigation::class)->forBusiness($business, $actor);
        $visible = app(BranchAccess::class)->visibleNavigation($business, $actor, $tree);
        $visible = $this->operationalNavigation($visible);
        $request->attributes->set($this->treeKey($request, $business, $actor), $visible);
        return $visible;
    }

    /** Old scopes remain registered for historical approvals and permissions. Hide
     * duplicate links only when their new working destination is visible to this user. */
    private function operationalNavigation(Collection $tree): Collection
    {
        $hasSales = $tree->firstWhere('slug', 'sales')?->menus->contains('slug', 'online-orders') ?? false;
        $hasDelivery = $tree->firstWhere('slug', 'logistics')?->menus->firstWhere('slug', 'delivery')?->children->contains('slug', 'delivery-list') ?? false;
        return $tree->map(function ($module) use ($hasSales, $hasDelivery) {
            if ($module->slug !== 'ecommerce') return $module;
            $module = clone $module;
            $module->setRelation('menus', $module->menus->map(function ($menu) use ($hasSales, $hasDelivery) {
                if ($menu->slug !== 'online-orders') return $menu;
                $menu = clone $menu;
                $menu->setRelation('children', $menu->children->reject(fn ($child) =>
                    ($hasSales && $child->slug === 'online-order-list') || ($hasDelivery && $child->slug === 'fulfillment')
                )->values());
                if ($menu->children->isEmpty()) return null;
                $menu->name = 'Customer Requests';
                $menu->name_bn = 'কাস্টমারের অনুরোধ';
                return $menu;
            })->filter()->values());
            return $module->menus->isEmpty() ? null : $module;
        })->filter()->values();
    }

    public function hasChild(Request $request, ?BusinessUser $actor, string $module, string $menu, string $child): bool
    {
        $business = $request->attributes->get('current_business');
        if (!$business instanceof Business || !$actor || (int) $actor->business_id !== (int) $business->id) {
            return false;
        }
        $tree = $request->attributes->get($this->treeKey($request, $business, $actor)) ?? $this->forRequest($request, $actor);
        return $tree->firstWhere('slug', $module)
            ?->menus->firstWhere('slug', $menu)?->children->contains('slug', $child) ?? false;
    }

    private function treeKey(Request $request, Business $business, BusinessUser $actor): string
    {
        return 'sidebar_navigation.'.$business->id.'.'.$actor->id.'.'.$request->attributes->get('current_branch')?->id;
    }

    public static function activeScope(Request $request, ?Collection $visible = null): array
    {
        $route=(string)$request->route()?->getName();
        if($route==='business.admin.feature') {
            $scope = [(string)$request->route('module'),(string)$request->route('menu'),(string)$request->route('child')];
        } elseif(str_starts_with($route,'business.admin.')) {
            $parts=explode('.',substr($route,strlen('business.admin.')));
            $scope = [$parts[0]??'', $parts[1]??'', $parts[2]??''];
        } else {
            $scope = [(string)$request->segment(1),(string)$request->segment(2),(string)$request->segment(3)];
        }

        // Legacy pages can still be opened from saved links. Highlight a canonical
        // destination only when this actor can actually see its replacement link.
        if ($scope === ['ecommerce', 'online-orders', 'online-order-list']
            && ($visible?->firstWhere('slug', 'sales')?->menus->contains('slug', 'online-orders') ?? false)) {
            return ['sales', 'online-orders', ''];
        }
        if ($scope === ['ecommerce', 'online-orders', 'fulfillment']
            && ($visible?->firstWhere('slug', 'logistics')?->menus->firstWhere('slug', 'delivery')?->children->contains('slug', 'delivery-list') ?? false)) {
            return ['logistics', 'delivery', 'delivery-list'];
        }
        return $scope;
    }
}
