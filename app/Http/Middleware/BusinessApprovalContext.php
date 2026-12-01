<?php
namespace App\Http\Middleware;

use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalRegistry;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\DeferredApprovalService;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Universal approval gate. A Pending financial/stock action never reaches its controller. */
class BusinessApprovalContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD') || $request->isMethod('OPTIONS')) return $next($request);
        $business=$request->attributes->get('current_business');
        if (!$business || DB::getDriverName()!=='mysql' || !Schema::hasTable('approval_workflows')) return $next($request);
        $resolver=app(ApprovalScopeResolver::class);
        $scope=$resolver->forRequest($request);
        if (!$scope) {
            // Fail closed when an active parent workflow exists but a custom write
            // route does not match the Module/Menu/Child navigation hierarchy.
            $name=(string)$request->route()?->getName();
            if (str_starts_with($name,'business.admin.') && !str_starts_with($name,'business.admin.approval.')) {
                $parts=explode('.',substr($name,strlen('business.admin.')));
                $moduleId=DB::table('modules')->where('slug',$parts[0]??'')->value('id');
                if ($moduleId) {
                    $keys=['module:'.$moduleId];
                    $menuId=DB::table('menus')->where('module_id',$moduleId)->where('slug',$parts[1]??'')->value('id');
                    if ($menuId) $keys[]='menu:'.$menuId;
                    if (DB::table('approval_workflows')->where('business_id',$business->id)
                        ->where('is_enabled',true)->whereIn('scope_key',$keys)->exists()) {
                        throw ValidationException::withMessages(['approval'=>t(
                            'This write route is not mapped to an approval menu. Contact an administrator; the action was not posted.',
                            'এই কাজের approval মেনু ম্যাপ করা নেই। অ্যাডমিনকে জানান; কোনো ডাটা পোস্ট হয়নি।'
                        )]);
                    }
                }
            }
            return $next($request);
        }
        $routeName=(string)$request->route()?->getName();
        $action=$resolver->action($routeName,$request->getMethod());
        if (!$action) return $next($request);
        $workflow=$resolver->workflow((int)$business->id,$scope);
        $legacy=app(ApprovalRegistry::class)->forRoute($routeName);
        // Existing safe master-data inserts have a real Pending source row (inactive until approved).
        // Retain that tested trigger path for backward compatibility.
        if ($legacy && $action==='create') {
            $actor=Auth::guard('business_admin')->user();
            DB::statement('SET @saas_approval_target_table=?, @saas_approval_required=?, @saas_approval_workflow_id=?, @saas_actor_id=?',[
                $legacy['table'], $workflow ? 1 : 0, $workflow?->id, $actor?->getAuthIdentifier(),
            ]);
            try { return $next($request); }
            finally { DB::statement('SET @saas_approval_target_table=NULL, @saas_approval_required=NULL, @saas_approval_workflow_id=NULL, @saas_approval_desired_active=NULL'); }
        }
        if (!$workflow) return $next($request);
        if (!Schema::hasTable('approval_deferred_actions')) {
            throw ValidationException::withMessages(['approval'=>t('Run the approval deferred-actions migration before enabling this workflow.', 'ওয়ার্কফ্লো চালুর আগে deferred-actions migration চালান।')]);
        }
        $actor=Auth::guard('business_admin')->user();
        abort_unless($actor && (int)$actor->business_id===(int)$business->id && $actor->is_active,403);
        // Prevent an unauthorized user from lodging a request for an action they cannot perform.
        app(Access::class)->check($request,$scope['module'],$scope['menu'],$scope['child'],$action);
        $approvers=DB::table('approval_workflow_steps')->where('workflow_id',$workflow->id)
            ->where('approver_user_id',$actor->id)->exists();
        if ($approvers) {
            throw ValidationException::withMessages(['approval'=>t('The requester cannot be in their own approval chain.', 'আবেদনকারী নিজের অনুমোদন ধাপে থাকতে পারবেন না।')]);
        }
        return app(DeferredApprovalService::class)->stage($request,(int)$business->id,$actor,$workflow,$action);
    }
}
