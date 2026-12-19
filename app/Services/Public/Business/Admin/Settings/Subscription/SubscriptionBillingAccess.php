<?php

namespace App\Services\Public\Business\Admin\Settings\Subscription;

use App\Models\{Business, BusinessCategoryMenu, BusinessCategoryModule, BusinessMenu, BusinessModule, BusinessSubscription, BusinessUser, Menu, Module};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Http\Request;

/** Billing-only renewal access. It never grants an operational feature of an expired plan. */
final class SubscriptionBillingAccess
{
    public function allowed(Business $business, BusinessUser $actor, string $action = 'view'): bool
    {
        if (!in_array($action, ['view', 'create'], true) || !$business->is_active || $business->approval_status !== 'Approved'
            || (int) $actor->business_id !== (int) $business->id || !$actor->is_active || $actor->approval_status !== 'Approved') return false;
        $category = $business->category()->first();
        $role = $actor->role()->where('business_id', $business->id)->where('is_active', true)->where('approval_status', 'Approved')->first();
        if (!$category || !$category->is_active || $category->approval_status !== 'Approved' || !$role
            || !app(BranchAccess::class)->global($business, $actor)) return false;
        $module = Module::where('slug', 'settings')->where('is_active', true)->where('approval_status', 'Approved')->first();
        if (!$module) return false;
        $menu = Menu::where('module_id', $module->id)->where('slug', 'subscription')->where('is_active', true)->where('approval_status', 'Approved')->first();
        if (!$menu || $menu->children()->exists()) return false;
        foreach ([[BusinessCategoryModule::class, 'module_id', $module->id], [BusinessCategoryMenu::class, 'menu_id', $menu->id]] as [$model, $field, $id]) {
            if (!$model::where('business_category_id', $category->id)->where($field, $id)->where('is_active', true)->where('approval_status', 'Approved')->exists()) return false;
        }
        $subscriptionIds = BusinessSubscription::where('business_id', $business->id)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->latest('starts_at')->latest('id')->limit(1)->pluck('id')->all();
        $currentId = BusinessSubscription::where('business_id', $business->id)->where('subscription_status', 'active')
            ->where('is_active', true)->whereNull('canceled_at')->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('starts_at')->latest('id')->value('id');
        if ($currentId) $subscriptionIds[] = $currentId;
        foreach ([[BusinessModule::class, 'module_id', $module->id], [BusinessMenu::class, 'menu_id', $menu->id]] as [$model, $field, $id]) {
            $denied = $model::where('business_id', $business->id)->where($field, $id)->where('source', 'Override')
                ->where(fn ($q) => $q->whereNull('business_subscription_id')->orWhereIn('business_subscription_id', $subscriptionIds))
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->where('is_enabled', false)->exists();
            if ($denied) return false;
        }
        if ((int) $actor->user_id === (int) $business->owner_id && $role->is_owner) return true;
        $permissions = $actor->accesses()->where('module_id', $module->id)->where('menu_id', $menu->id)
            ->whereNull('child_menu_id')->where('is_active', true)->where('approval_status', 'Approved')->where('can_view', true);
        if ($action !== 'view') $permissions->where('can_'.$action, true);
        return $permissions->exists();
    }

    public function check(Request $request, string $action = 'view'): array
    {
        $business = $request->attributes->get('current_business');
        $user = $request->user('business_admin');
        abort_unless($business instanceof Business && $user instanceof BusinessUser && $this->allowed($business, $user, $action), 403);
        return ['business' => $business, 'user' => $user, 'businessKey' => $business->domain,
            'modules' => app(BusinessNavigation::class)->forBusiness($business, $user)];
    }
}
