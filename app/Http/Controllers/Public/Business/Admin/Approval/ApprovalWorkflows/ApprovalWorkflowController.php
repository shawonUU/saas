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
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalActionRegistry,ApprovalPolicyResolver,ApprovalHistory};
use Illuminate\Support\Str;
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
        $actions=app(ApprovalActionRegistry::class);$policy=app(ApprovalPolicyResolver::class);$actionOptions=[];
        foreach($actions->actions() as $action){
            try{$scope=$actions->scope($action);}catch(ValidationException $e){continue;}
            if(!$tree->contains(fn($m)=>(int)$m->id===$scope['module_id']&&$m->menus->contains(fn($n)=>(int)$n->id===$scope['menu_id']&&($scope['child_menu_id']===null||$n->children->contains('id',$scope['child_menu_id'])))))continue;
            $actionOptions[]=$scope+['key'=>$action,'fields'=>$policy->fields($action)];
        }
        $warehouses=DB::table('warehouses')->where('business_id',$business->id)->whereNull('deleted_at')->where('is_active',true)->where('approval_status','Approved')->orderBy('name')->get(['id','name']);
        $branches=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class)->active($business)->orderBy('name')->get(['id','name']);
        $versions=DB::table('approval_workflow_versions')->where('business_id',$business->id)->whereIn('workflow_id',$records->pluck('id'))->orderByDesc('version_no')->get()->groupBy('workflow_id');
        return view('public.business.admin.approval.approval-workflows.index', compact('records', 'scopeTree', 'users', 'business', 'permissions','actionOptions','warehouses','branches','versions'));
    }

    public function store(Request $request, string $business, Access $access, ApprovalRegistry $registry)
    {
        $ctx = $access->check($request, 'approval', 'approval-workflows', null, 'create');
        $this->save($request, $ctx['business']->id, $registry, null, $ctx['user']->id);
        return back()->with('success', t('Approval workflow saved.', 'অনুমোদন ওয়ার্কফ্লো সংরক্ষিত।'));
    }

    public function update(Request $request, string $business, int $record, Access $access, ApprovalRegistry $registry)
    {
        $ctx = $access->check($request, 'approval', 'approval-workflows', null, 'update');
        $existing = ApprovalWorkflow::where('business_id', $ctx['business']->id)->findOrFail($record);
        $this->save($request, $ctx['business']->id, $registry, $existing, $ctx['user']->id);
        return back()->with('success', t('Approval workflow updated.', 'অনুমোদন ওয়ার্কফ্লো আপডেট হয়েছে।'));
    }

    private function save(Request $request, int $businessId, ApprovalRegistry $registry, ?ApprovalWorkflow $existing = null, ?int $actorId = null): void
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
            'action_key'=>['nullable','string','max:100'],
            'priority'=>['nullable','integer','min:1','max:1000000'],
            'sla_hours'=>['nullable','integer','min:0','max:8760'],
            'conditions'=>['nullable','array:min_total,max_total,warehouse_id,from_warehouse_id,to_warehouse_id,branch_id,from_branch_id,to_branch_id,operation'],
            'conditions.*'=>['nullable','string','max:30'],
            'expected_version'=>['nullable','integer','min:1'],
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
        if ((!empty($validated['menu_id'])&&!$menu)||(!empty($validated['child_menu_id'])&&!$child)||!$module || !$module->is_active || $module->approval_status !== 'Approved'
            || $module->slug === 'approval' || ($menu && ((int)$menu->module_id !== (int)$module->id
            || !$menu->is_active || $menu->approval_status !== 'Approved'))
            || ($child && (!$menu || (int)$child->menu_id !== (int)$menu->id
            || !$child->is_active || $child->approval_status !== 'Approved'))
            || (!$menu && !empty($validated['child_menu_id']))) {
            throw ValidationException::withMessages(['module_id'=>t('Invalid Module, Menu or Child Menu relationship.', 'মডিউল, মেনু বা চাইল্ড মেনুর সম্পর্ক সঠিক নয়।')]);
        }
        $scopeKey = $child ? 'child:'.$child->id : ($menu ? 'menu:'.$menu->id : 'module:'.$module->id);
        $business = Business::findOrFail($businessId);
        $action=$validated['action_key']??null;$priority=(int)($validated['priority']??100);$sla=(int)($validated['sla_hours']??0);
        $rules=[];$actionRegistry=app(ApprovalActionRegistry::class);
        if($action){
            if(!in_array($action,$actionRegistry->actions(),true))throw ValidationException::withMessages(['action_key'=>'Unknown registered business action.']);
            $scope=$actionRegistry->scope($action);
            if($scope!==['module_id'=>(int)$module->id,'menu_id'=>$menu?(int)$menu->id:null,'child_menu_id'=>$child?(int)$child->id:null])throw ValidationException::withMessages(['action_key'=>'Choose the exact registered Module/Menu/Child Menu for this action.']);
            $rules=app(ApprovalPolicyResolver::class)->normalize($business,$action,$validated['conditions']??[]);
            $scopeKey=$existing?->scope_key??('action:'.Str::uuid());
        }elseif(array_filter($validated['conditions']??[],fn($v)=>$v!==null&&$v!==''))throw ValidationException::withMessages(['conditions'=>'Select a registered action before adding conditions.']);
        if($existing&&($existing->action_key?:null)!==$action)throw ValidationException::withMessages(['action_key'=>'Create a new workflow to change its business action.']);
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
        if ($existing && ($existing->scope_key !== $scopeKey || (int)$existing->module_id!==(int)$module->id || (int)$existing->menu_id!==(int)($menu?->id) || (int)$existing->child_menu_id!==(int)($child?->id))) {
            throw ValidationException::withMessages(['scope_key' => t('To change scope, create a new workflow.', 'স্কোপ বদলাতে নতুন ওয়ার্কফ্লো তৈরি করুন।')]);
        }
        DB::transaction(function () use ($validated, $stepUsers, $businessId, $module, $menu, $child, $existing, $scopeKey,$action,$rules,$priority,$sla,$actorId): void {
            Business::whereKey($businessId)->lockForUpdate()->firstOrFail();
            if($validated['is_enabled'] && (!$existing || !$existing->is_enabled) && $module->slug==='sales' && (!$menu || $menu->slug==='restaurant-pos') && !$child){
                $open=DB::table('orders as o')->join('order_items as i','i.order_id','=','o.id')->where('o.business_id',$businessId)->where('i.business_id',$businessId)->where('o.order_type','restaurant')->where('o.status','draft')->whereNull('o.deleted_at')->whereNull('i.deleted_at')->whereIn('i.kitchen_status',['queued','preparing','ready','served'])->exists();
                if($open)throw ValidationException::withMessages(['is_enabled'=>t('Complete already-dispatched unbilled restaurant checks before enabling bill approval.','বিল অনুমোদন চালুর আগে কিচেনে পাঠানো পুরোনো বিল সম্পন্ন করুন।')]);
            }
            $workflow = $existing
                ? ApprovalWorkflow::where('business_id', $businessId)->lockForUpdate()->findOrFail($existing->id)
                : new ApprovalWorkflow(['business_id'=>$businessId, 'scope_key'=>$scopeKey]);
            if($existing && isset($validated['expected_version']) && (int)$validated['expected_version']!==(int)$workflow->version_no)throw ValidationException::withMessages(['name'=>'Workflow was edited by another user. Reload before saving.']);
            if($existing)app(ApprovalHistory::class)->version($businessId,(int)$workflow->id,null);
            $old = $existing ? $workflow->steps()->orderBy('step_order')->get() : collect();
            $unchanged = $existing && $old->count() === count($stepUsers)
                && $old->pluck('approver_user_id')->map(fn ($id) => $id === null ? null : (int)$id)->all() === $stepUsers;
            if ($existing && !$unchanged && DB::table('approval_requests')->where('workflow_id', $workflow->id)
                ->where('approval_status', 'Pending')->whereNull('action_key')->exists()) {
                throw ValidationException::withMessages(['step_users'=>t('Finish or cancel pending requests before changing their approvers.', 'অনুমোদনকারী পরিবর্তনের আগে পেন্ডিং আবেদন নিষ্পত্তি বা বাতিল করুন।')]);
            }
            if (!$existing && ApprovalWorkflow::where('business_id', $businessId)
                ->where('scope_key', $scopeKey)->exists()) {
                throw ValidationException::withMessages(['scope_key'=>t('Workflow exists. Use Edit instead.', 'ওয়ার্কফ্লো আছে; Edit ব্যবহার করুন।')]);
            }
            $workflow->fill(['module_id'=>$module->id, 'menu_id'=>$menu?->id, 'child_menu_id'=>$child?->id,
                'name'=>$validated['name'], 'is_enabled'=>(bool)$validated['is_enabled'],
                'description'=>$validated['description']??null,'action_key'=>$action,'priority'=>$priority,'conditions'=>json_encode($rules,JSON_THROW_ON_ERROR),'sla_hours'=>$sla,'version_no'=>$existing?(int)$workflow->version_no+1:1]);
            $workflow->save();
            if (!$unchanged) {
                $workflow->steps()->delete();
                foreach ($stepUsers as $i => $userId) {
                    $workflow->steps()->create(['business_id'=>$businessId, 'step_order'=>$i+1,
                        'approver_user_id'=>$userId, 'approver_role_id'=>null]);
                }
            }
            app(ApprovalHistory::class)->version($businessId,(int)$workflow->id,$actorId);
        });
    }
}
