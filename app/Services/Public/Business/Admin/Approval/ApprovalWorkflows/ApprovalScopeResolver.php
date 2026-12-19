<?php
namespace App\Services\Public\Business\Admin\Approval\ApprovalWorkflows;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Resolve a Business Admin route to the existing global Module > Menu > Child Menu tree. */
class ApprovalScopeResolver
{
    // Credential/reset-token and session operations are not business document postings.
    // Keep exact route names: authorization/user management writes still need approval scopes.
    private const AUTHENTICATION_WRITES = [
        'business.admin.password.email',
        'business.admin.password.update',
        'business.admin.login.post',
        'business.admin.logout',
    ];

    public function forRequest(Request $request): ?array
    {
        $name = (string) $request->route()?->getName();
        $prefix = 'business.admin.';
        if (!str_starts_with($name, $prefix)) return null;
        $parts = explode('.', substr($name, strlen($prefix)));
        if (count($parts) < 3 || $parts[0] === 'approval') return null;
        $module = DB::table('modules')->where('slug', $parts[0])->where('is_active', true)
            ->where('approval_status', 'Approved')->first(['id', 'slug']);
        if (!$module) return null;
        $menu = DB::table('menus')->where('module_id', $module->id)->where('slug', $parts[1])
            ->where('is_active', true)->where('approval_status', 'Approved')->first(['id', 'slug']);
        if (!$menu) return null;
        $child = count($parts) >= 4 ? DB::table('child_menus')->where('menu_id', $menu->id)
            ->where('slug', $parts[2])->whereNull('deleted_at')->where('is_active', true)
            ->where('approval_status', 'Approved')->first(['id', 'slug']) : null;
        return ['module_id'=>(int)$module->id, 'menu_id'=>(int)$menu->id,
            'child_menu_id'=>$child ? (int)$child->id : null,
            'module'=>$module->slug, 'menu'=>$menu->slug, 'child'=>$child?->slug];
    }

    public function workflow(int $businessId, array $scope): ?object
    {
        $keys = array_filter([
            $scope['child_menu_id'] ? 'child:'.$scope['child_menu_id'] : null,
            'menu:'.$scope['menu_id'], 'module:'.$scope['module_id'],
        ]);
        $rank = array_flip(array_values($keys));
        return DB::table('approval_workflows')->where('business_id', $businessId)
            ->where('is_enabled', true)->whereIn('scope_key', array_values($keys))
            ->get()->sortBy(fn($row) => $rank[$row->scope_key] ?? 99)->first();
    }

    public function action(string $routeName, string $method): ?string
    {
        if (in_array($routeName, self::AUTHENTICATION_WRITES, true)) return null;
        if (in_array($routeName, \App\Services\Public\Business\Admin\Settings\Subscription\SubscriptionRoutes::writes(), true)) return null;
        $tokens = explode('.', $routeName);
        $last = strtolower((string)end($tokens));
        if (in_array($last, ['quote','preview','estimate','search','validate','index','show','tables','options','receipt','kot','export'], true)) return null;
        if (in_array(strtoupper($method), ['GET','HEAD','OPTIONS'], true)) return null;
        if (in_array($last, ['destroy','delete','remove','void'], true) || strtoupper($method) === 'DELETE') return 'delete';
        if (in_array($last, ['store','create','new','transfer'], true)) return 'create';
        return 'update';
    }
}
