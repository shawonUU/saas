<?php
namespace App\Http\Controllers\Public\Business\Admin\Approval\ApprovalWorkflows;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\BusinessUserAccess;
use App\Models\ChildMenu;
use App\Models\Menu;
use App\Models\Module;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalRegistry;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalWorkflowController extends Controller
{
    public function index(Request $request, string $business, Access $access, ApprovalRegistry $registry)
    {
        $ctx = $access->check($request, 'approval', 'approval-workflows');
        $business = $ctx['business'];
        $permissions = $access->permissions($ctx, 'approval', 'approval-workflows');
        $tree = app(BusinessNavigation::class)->forBusiness($business);
        $scopeTree = $tree->filter(fn($m) => $m->slug !== 'approval')->map(fn($m) => [
            'id'=>(int)$m->id, 'label'=>t($m->name, $m->name_bn),
            'menus'=>$m->menus->map(fn($n) => [
                'id'=>(int)$n->id, 'label'=>t($n->name, $n->name_bn),
                'children'=>$n->children->map(fn($c) => [
                    'id'=>(int)$c->id,'label'=>t($c->name, $c->name_bn),
                ])->values()->all(),
            ])->values()->all(),
        ])->values()->all();
        $records = ApprovalWorkflow::with('steps.approverUser')->withCount('pendingRequests')
            ->where('business_id', $business->id)->orderByDesc('id')->paginate(15);
        $users = BusinessUser::where('business_id', $business->id)->where('is_active', true)
            ->where('approval_status', 'Approved')->orderBy('name')->get(['id', 'business_id', 'name', 'email']);
        return view('public.business.admin.approval.approval-workflows.index', compact('records', 'scopeTree', 'users', 'business', 'permissions'));
    }

    public function store(Request $request, string $business, Access $access, ApprovalRegistry $registry)
    {
        $ctx = $access->check($request, 'approval', 'approval-workflows', null, 'create');
        $this->save($request, $ctx['business']->id, $registry);
        return back()->with('success', t('Approval workflow saved.', 'অনুমোদন ওয়ার্কফ্লো সংরক্ষিত।'));
    }

    public function update(Request $request, string $business, int $record, Access $access, ApprovalRegistry $registry)
    {
        $ctx = $access->check($request, 'approval', 'approval-workflows', null, 'update');
        $existing = ApprovalWorkflow::where('business_id', $ctx['business']->id)->findOrFail($record);
        $this->save($request, $ctx['business']->id, $registry, $existing);
        return back()->with('success', t('Approval workflow updated.', 'অনুমোদন ওয়ার্কফ্লো আপডেট হয়েছে।'));
    }

    private function save(Request $request, int $businessId, ApprovalRegistry $registry, ?ApprovalWorkflow $existing = null): void
    {
        $validated = $request->validate([
            'module_id'=>['required','integer','min:1'],
            'menu_id'=>['nullable','integer','min:1'],
            'child_menu_id'=>['nullable','integer','min:1'],
            'name' => ['required', 'string', 'max:160'],
            'is_enabled' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'step_users' => ['required', 'array', 'min:1'],
            'step_users.*' => ['required', 'integer'],
        ]);
        $stepUsers = array_map('intval', array_values($validated['step_users']));
        $distinctUsers = array_values(array_unique($stepUsers));
        $known = BusinessUser::where('business_id', $businessId)->where('is_active', true)
            ->where('approval_status', 'Approved')->whereIn('id', $distinctUsers)->count();
        if ($known !== count($distinctUsers)) {
            throw ValidationException::withMessages(['step_users' => t('Every step must use an active user from this business.', 'প্রতিটি ধাপে এই বিজনেসের সক্রিয় ইউজার নির্বাচন করুন।')]);
        }

        $module = Module::find($validated['module_id']);
        $menu = !empty($validated['menu_id']) ? Menu::find($validated['menu_id']) : null;
        $child = !empty($validated['child_menu_id']) ? ChildMenu::find($validated['child_menu_id']) : null;
        if (!$module || !$module->is_active || $module->approval_status !== 'Approved'
            || $module->slug === 'approval' || ($menu && ((int)$menu->module_id !== (int)$module->id
            || !$menu->is_active || $menu->approval_status !== 'Approved'))
            || ($child && (!$menu || (int)$child->menu_id !== (int)$menu->id
            || !$child->is_active || $child->approval_status !== 'Approved'))
            || (!$menu && !empty($validated['child_menu_id']))) {
            throw ValidationException::withMessages(['module_id'=>t('Invalid Module, Menu or Child Menu relationship.', 'মডিউল, মেনু বা চাইল্ড মেনুর সম্পর্ক সঠিক নয়।')]);
        }
        $scopeKey = $child ? 'child:'.$child->id : ($menu ? 'menu:'.$menu->id : 'module:'.$module->id);
        $business = Business::findOrFail($businessId);
        $tree = app(BusinessNavigation::class)->forBusiness($business);
        $entitled = $tree->contains(fn($m) => (int)$m->id === (int)$module->id
            && (!$menu || $m->menus->contains(fn($n) => (int)$n->id === (int)$menu->id
            && (!$child || $n->children->contains('id', $child->id)))));
        if (!$entitled) throw ValidationException::withMessages(['module_id'=>t('Feature is outside this business subscription.', 'এই বিজনেসের সাবস্ক্রিপশনে ফিচারটি নেই।')]);
        if ($validated['is_enabled']) {
            // Naming a user as approver must not create an unusable approval queue.
            // Staff still need their explicit Pending Approvals View + Update grant.
            $approvalModule = Module::where('slug', 'approval')->first();
            $approvalMenu = $approvalModule?->menus()->where('slug', 'pending-approvals')->first();
            if (!$approvalMenu) {
                throw ValidationException::withMessages(['step_users' => t('Pending Approvals menu is not configured.', 'Pending Approvals মেনু কনফিগার করা নেই।')]);
            }
            $grants = BusinessUserAccess::whereIn('business_user_id', $stepUsers)
                ->where('module_id', $approvalModule->id)->where('menu_id', $approvalMenu->id)
                ->whereNull('child_menu_id')->where('can_view', true)->where('can_update', true)
                ->where('is_active', true)->where('approval_status', 'Approved')
                ->pluck('business_user_id')->map(fn ($id) => (int)$id)->all();
            $people = BusinessUser::with('role')->where('business_id', $businessId)->whereIn('id', $stepUsers)->get();
            foreach ($people as $person) {
                if (!$person->isOwnerOf($business) && !in_array((int)$person->id, $grants, true)) {
                    throw ValidationException::withMessages(['step_users' => t('Grant Pending Approvals View and Update access to ', 'Pending Approvals-এর View ও Update access দিন: ').$person->name]);
                }
            }
        }
        if ($existing && $existing->scope_key !== $scopeKey) {
            throw ValidationException::withMessages(['scope_key' => t('To change scope, create a new workflow.', 'স্কোপ বদলাতে নতুন ওয়ার্কফ্লো তৈরি করুন।')]);
        }
        DB::transaction(function () use ($validated, $stepUsers, $businessId, $module, $menu, $child, $existing, $scopeKey): void {
            $workflow = $existing
                ? ApprovalWorkflow::where('business_id', $businessId)->lockForUpdate()->findOrFail($existing->id)
                : new ApprovalWorkflow(['business_id'=>$businessId, 'scope_key'=>$scopeKey]);
            $old = $existing ? $workflow->steps()->orderBy('step_order')->get() : collect();
            $unchanged = $existing && $old->count() === count($stepUsers)
                && $old->pluck('approver_user_id')->map(fn ($id) => $id === null ? null : (int)$id)->all() === $stepUsers;
            if ($existing && !$unchanged && DB::table('approval_requests')->where('workflow_id', $workflow->id)
                ->where('approval_status', 'Pending')->exists()) {
                throw ValidationException::withMessages(['step_users'=>t('Finish or cancel pending requests before changing their approvers.', 'অনুমোদনকারী পরিবর্তনের আগে পেন্ডিং আবেদন নিষ্পত্তি বা বাতিল করুন।')]);
            }
            if (!$existing && ApprovalWorkflow::where('business_id', $businessId)
                ->where('scope_key', $scopeKey)->exists()) {
                throw ValidationException::withMessages(['scope_key'=>t('Workflow exists. Use Edit instead.', 'ওয়ার্কফ্লো আছে; Edit ব্যবহার করুন।')]);
            }
            $workflow->fill(['module_id'=>$module->id, 'menu_id'=>$menu?->id, 'child_menu_id'=>$child?->id,
                'name'=>$validated['name'], 'is_enabled'=>(bool)$validated['is_enabled'],
                'description'=>$validated['description']??null]);
            $workflow->save();
            if (!$unchanged) {
                $workflow->steps()->delete();
                foreach ($stepUsers as $i => $userId) {
                    $workflow->steps()->create(['business_id'=>$businessId, 'step_order'=>$i+1,
                        'approver_user_id'=>$userId, 'approver_role_id'=>null]);
                }
            }
        });
    }
}
