<?php
namespace App\Http\Middleware;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalRegistry;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class BusinessApprovalContext
{
    public function handle(Request $request,Closure $next): Response
    {
        $business=$request->attributes->get('current_business');
        $route=app(ApprovalRegistry::class)->forRoute($request->route()?->getName());
        if (!$business || !$route || DB::getDriverName()!=='mysql' || !Schema::hasTable('approval_workflows')) return $next($request);
        $module=DB::table('modules')->where('slug',$route['module'])->value('id');
        $menu=$module ? DB::table('menus')->where('module_id',$module)->where('slug',$route['menu'])->value('id') : null;
        $child=$route['child'] && $menu ? DB::table('child_menus')->where('menu_id',$menu)->where('slug',$route['child'])->value('id') : null;
        $workflow=null;
        if($module && $menu) {
            $workflow=DB::table('approval_workflows')->where('business_id',$business->id)
                ->whereIn('scope_key',array_filter(['module:'.$module,'menu:'.$menu,$child ? 'child:'.$child : null]))->where('is_enabled',true)
                ->orderByRaw("CASE WHEN scope_key = ? THEN 0 WHEN scope_key = ? THEN 1 ELSE 2 END",[$child ? 'child:'.$child : 'none','menu:'.$menu])->first();
        }
        $actor=Auth::guard('business_admin')->user();
        // Explicit request-scoped variables: never mark unrelated child/ledger records Pending.
        DB::statement('SET @saas_approval_target_table=?, @saas_approval_required=?, @saas_approval_workflow_id=?, @saas_actor_id=?',[
            $route['table'], $workflow ? 1 : 0, $workflow?->id, $actor?->getAuthIdentifier(),
        ]);
        try { return $next($request); }
        finally {
            DB::statement('SET @saas_approval_target_table=NULL, @saas_approval_required=NULL, @saas_approval_workflow_id=NULL, @saas_approval_desired_active=NULL');
        }
    }
}
