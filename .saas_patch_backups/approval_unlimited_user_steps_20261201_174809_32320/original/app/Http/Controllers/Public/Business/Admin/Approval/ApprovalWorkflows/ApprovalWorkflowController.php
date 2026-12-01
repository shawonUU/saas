<?php
namespace App\Http\Controllers\Public\Business\Admin\Approval\ApprovalWorkflows;
use App\Http\Controllers\Controller;
use App\Models\BusinessRole;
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
    public function index(Request $request,string $business,Access $access,ApprovalRegistry $registry)
    {
        $ctx=$access->check($request,'approval','approval-workflows');$business=$ctx['business'];
        $permissions=$access->permissions($ctx,'approval','approval-workflows');
        $tree=app(BusinessNavigation::class)->forBusiness($business);
        $scopes=[];
        foreach($tree as $m){
            $mSupported=$registry->isSupported('module',$m->id);
            if($m->slug==='approval')continue;
            $scopes[]=['key'=>'module:'.$m->id,'name'=>t($m->name,$m->name_bn),'supported'=>$mSupported];
            foreach($m->menus as $menu){
                $supported=$registry->isSupported('menu',$menu->id);
                $scopes[]=['key'=>'menu:'.$menu->id,'name'=>t($m->name,$m->name_bn).' / '.t($menu->name,$menu->name_bn),'supported'=>$supported];
                foreach($menu->children as $child) $scopes[]=['key'=>'child:'.$child->id,'name'=>t($m->name,$m->name_bn).' / '.t($menu->name,$menu->name_bn).' / '.t($child->name,$child->name_bn),'supported'=>$registry->isSupported('child',$child->id)];
            }
        }
        $records=ApprovalWorkflow::with('steps')->where('business_id',$business->id)->orderByDesc('id')->paginate(15);
        $roles=BusinessRole::where('business_id',$business->id)->where('is_active',true)->orderBy('name')->get();
        return view('public.business.admin.approval.approval-workflows.index',compact('records','scopes','roles','business','permissions'));
    }

    public function store(Request $request,string $business,Access $access,ApprovalRegistry $registry)
    {
        $ctx=$access->check($request,'approval','approval-workflows',null,'create');
        $this->save($request,$ctx['business']->id,$registry);
        return back()->with('success',t('Approval workflow saved.','অনুমোদন ওয়ার্কফ্লো সংরক্ষিত।'));
    }

    public function update(Request $request,string $business,int $record,Access $access,ApprovalRegistry $registry)
    {
        $ctx=$access->check($request,'approval','approval-workflows',null,'update');
        $existing=ApprovalWorkflow::where('business_id',$ctx['business']->id)->findOrFail($record);
        $this->save($request,$ctx['business']->id,$registry,$existing);
        return back()->with('success',t('Approval workflow updated.','অনুমোদন ওয়ার্কফ্লো আপডেট হয়েছে।'));
    }

    private function save(Request $request,int $businessId,ApprovalRegistry $registry,?ApprovalWorkflow $existing=null): void
    {
        $validated=$request->validate([
            'scope_key'=>['required','regex:/^(module|menu|child):[1-9][0-9]*$/'],
            'name'=>['required','string','max:160'], 'is_enabled'=>['required','boolean'],
            'description'=>['nullable','string','max:1000'],
            'step_roles'=>['required','array','min:1','max:3'], 'step_roles.*'=>['nullable','integer'],
        ]);
        [$type,$rawId]=explode(':',$validated['scope_key']);$scopeId=(int)$rawId;
        $module=null;$menu=null;$child=null;
        if($type==='module')$module=Module::find($scopeId);
        elseif($type==='menu'){$menu=\App\Models\Menu::find($scopeId);$module=$menu?->module;}
        else {$child=\App\Models\ChildMenu::find($scopeId);$menu=$child?->menu;$module=$menu?->module;}
        if(!$module || !$module->is_active || $module->approval_status!=='Approved') throw ValidationException::withMessages(['scope_key'=>t('Invalid module/menu.','মডিউল বা মেনু সঠিক নয়।')]);
        $business=\App\Models\Business::findOrFail($businessId);
        $tree=app(BusinessNavigation::class)->forBusiness($business);
        $entitled=$tree->contains(fn($m)=>(int)$m->id===(int)$module->id && (!$menu || $m->menus->contains(fn($n)=>(int)$n->id===(int)$menu->id && (!$child || $n->children->contains('id',$child->id)))));
        if(!$entitled)throw ValidationException::withMessages(['scope_key'=>t('Feature is outside this business subscription.','এই বিজনেসের সাবস্ক্রিপশনে ফিচারটি নেই।')]);
        if($validated['is_enabled'] && !$registry->isSupported($type,$scopeId))throw ValidationException::withMessages(['scope_key'=>t('This write flow is not safe for automatic approval yet. Financial/stock posting requires explicit integration.','এই ফিচারের স্বয়ংক্রিয় অনুমোদন এখনো নিরাপদ নয়। স্টক/হিসাব পোস্টিংয়ের আলাদা ইন্টিগ্রেশন প্রয়োজন।')]);
        foreach($validated['step_roles'] as $roleId)if($roleId && !BusinessRole::where('business_id',$businessId)->where('is_active',true)->whereKey($roleId)->exists())throw ValidationException::withMessages(['step_roles'=>t('Invalid approver role.','অনুমোদনকারী রোল সঠিক নয়।')]);
        if($existing && $existing->scope_key!==$validated['scope_key'])throw ValidationException::withMessages(['scope_key'=>t('To change scope, create a new workflow.','স্কোপ বদলাতে নতুন ওয়ার্কফ্লো তৈরি করুন।')]);
        if(!$existing && ApprovalWorkflow::where('business_id',$businessId)->where('scope_key',$validated['scope_key'])->exists())
            throw ValidationException::withMessages(['scope_key'=>t('Workflow exists. Use Edit instead.','এই স্কোপে ওয়ার্কফ্লো আছে; Edit ব্যবহার করুন।')]);
        if($existing && DB::table('approval_requests')->where('workflow_id',$existing->id)->where('approval_status','Pending')->exists()) {
            $oldSteps=$existing->steps()->pluck('approver_role_id')->map(fn($v)=>$v===null?null:(int)$v)->all();
            $newSteps=[];
            foreach($validated['step_roles'] as $i=>$v) if($i===0 || $v) $newSteps[]=$v ? (int)$v : null;
            if($oldSteps!==$newSteps)throw ValidationException::withMessages(['step_roles'=>t('Complete pending requests before changing approver steps.','পেন্ডিং আবেদন শেষ না করে অনুমোদন ধাপ বদলানো যাবে না।')]);
        }
        DB::transaction(function()use($validated,$businessId,$module,$menu,$child,$existing){
            $workflow=$existing??ApprovalWorkflow::firstOrNew(['business_id'=>$businessId,'scope_key'=>$validated['scope_key']]);
            $workflow->fill(['module_id'=>$module->id,'menu_id'=>$menu?->id,'child_menu_id'=>$child?->id,'name'=>$validated['name'],
                'is_enabled'=>(bool)$validated['is_enabled'],'description'=>$validated['description']??null]);$workflow->save();
            $workflow->steps()->delete();
            $order=0;
            foreach(array_values($validated['step_roles']) as $i=>$roleId){
                if($i>0 && !$roleId)continue;
                $workflow->steps()->create(['business_id'=>$businessId,'step_order'=>++$order,'approver_role_id'=>$roleId ?: null]);
            }
        });
    }
}
