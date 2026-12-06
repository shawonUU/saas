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
        $tree=app(BusinessNavigation::class)->forBusiness($business,$actor);
        return app(BranchAccess::class)->visibleNavigation($business,$actor,$tree);
    }

    public static function activeScope(Request $request): array
    {
        $route=(string)$request->route()?->getName();
        if($route==='business.admin.feature')return [(string)$request->route('module'),(string)$request->route('menu'),(string)$request->route('child')];
        if(str_starts_with($route,'business.admin.')){
            $parts=explode('.',substr($route,strlen('business.admin.')));
            return [$parts[0]??'', $parts[1]??'', $parts[2]??''];
        }
        return [(string)$request->segment(1),(string)$request->segment(2),(string)$request->segment(3)];
    }
}
