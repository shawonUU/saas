<?php
namespace App\Http\Controllers\Authority\Admin\Businesses\Subscriptions\Plans;
use App\Http\Controllers\Controller;
use App\Models\BusinessCategory;
use App\Models\BusinessCategoryModule;
use App\Models\BusinessCategoryMenu;
use App\Models\BusinessCategoryChildMenu;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanModule;
use App\Models\SubscriptionPlanMenu;
use App\Models\SubscriptionPlanChildMenu;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class PlanController extends Controller
{
    public function index(Request $request)
    {
        $query=SubscriptionPlan::with(['category','modules','menus','childMenus'])
            ->withCount('subscriptions')->orderBy('business_category_id')->orderBy('sort_order');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'plan'=>['textAny',['name','slug']],
            'category'=>['relation','category','name'],'price'=>['amount','price'],
            'subscriptions'=>['count','subscriptions'],'status'=>['bool','is_active']
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'Plan'],'slug'=>['label'=>'Slug'],
            'category.name'=>['label'=>'Category'],'price'=>['label'=>'Price'],
            'subscriptions_count'=>['label'=>'Subscriptions'],'is_active'=>['label'=>'Active']
        ],'Subscription Plans'))return $response;
        return view('authority.admin.businesses.subscriptions.plans.index',[
            'records'=>$query->paginate($list->perPage($request,20))->withQueryString(),
            'categories'=>BusinessCategory::where('is_active',true)->orderBy('name')->get(),
            'tree'=>Module::with('menus.children')->where('is_active',true)->orderBy('sort_order')->get(),
            'allowed'=>$this->allowedFeatures()
        ]);
    }
    private function allowedFeatures(): array
    {
        $allowed=[];
        foreach (['module'=>[BusinessCategoryModule::class,'module_id'],
            'menu'=>[BusinessCategoryMenu::class,'menu_id'],
            'child'=>[BusinessCategoryChildMenu::class,'child_menu_id']] as $type=>[$model,$column]) {
            $allowed[$type]=$model::where('is_active',true)->get()->groupBy('business_category_id')
                ->map(fn($rows)=>$rows->pluck($column)->map(fn($id)=>(int)$id)->all())->all();
        }
        return $allowed;
    }
    public function create()
    {
        return $this->form(null);
    }
    public function edit(int $record)
    {
        return $this->form(SubscriptionPlan::findOrFail($record));
    }
    private function form(?SubscriptionPlan $plan)
    {
        return view('authority.admin.businesses.subscriptions.plans.form',[
            'plan'=>$plan,'categories'=>BusinessCategory::where('is_active',true)->orderBy('name')->get(),
            'tree'=>Module::with('menus.children')->where('is_active',true)->orderBy('sort_order')->get(),
            'selected'=>$plan ? [
                'module'=>$plan->modules()->where('is_enabled',true)->pluck('module_id')->all(),
                'menu'=>$plan->menus()->where('is_enabled',true)->pluck('menu_id')->all(),
                'child'=>$plan->childMenus()->where('is_enabled',true)->pluck('child_menu_id')->all(),
            ] : ['module'=>[],'menu'=>[],'child'=>[]],
        ]);
    }
    private function input(Request $request,?SubscriptionPlan $plan=null): array
    {
        $data=$request->validate([
            'business_category_id'=>['required','integer',Rule::exists('business_categories','id')->whereNull('deleted_at')],
            'name'=>['required','string','max:150'], 'slug'=>['required','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/','max:150',Rule::unique('subscription_plans','slug')->ignore($plan?->id)],
            'description'=>['nullable','string','max:2000'], 'price'=>['required','numeric','min:0','max:99999999'],
            'currency'=>['required','string','size:3'], 'billing_cycle'=>['required',Rule::in(['Monthly','Yearly'])],
            'billing_interval'=>['required','integer','min:1','max:120'], 'trial_days'=>['required','integer','min:0','max:365'],
            'is_active'=>['required','boolean'], 'features'=>['nullable','array'], 'features.*'=>['array'],
        ]);
        if ($plan && (int)$plan->business_category_id!==(int)$data['business_category_id']) abort(422,'Plan category cannot change.');
        if ($plan && str_ends_with($plan->slug,'-basic')) abort(403,'Basic plans are derived from category access, not manually edited.');
        $features=[];
        foreach ([
            'module'=>[BusinessCategoryModule::class,'module_id'],
            'menu'=>[BusinessCategoryMenu::class,'menu_id'],
            'child'=>[BusinessCategoryChildMenu::class,'child_menu_id'],
        ] as $type=>[$class,$field]) {
            $allowed=$class::where('business_category_id',$data['business_category_id'])->where('is_active',true)->pluck($field)->map(fn($v)=>(int)$v)->all();
            $ids=array_map('intval',array_keys($data['features'][$type]??[]));
            abort_unless(count($ids)===count(array_unique($ids)) && count(array_diff($ids,$allowed))===0,422,'Plan feature must belong to its category.');
            $features[$type]=$ids;
        }
        $tree=Module::with('menus.children')->whereIn('id',$features['module'])->get();
        $validMenu=$tree->flatMap(fn($m)=>$m->menus)->pluck('id')->all();
        abort_unless(count(array_diff($features['menu'],$validMenu))===0,422,'Select parent modules first.');
        $validChild=$tree->flatMap(fn($m)=>$m->menus->whereIn('id',$features['menu'])->flatMap(fn($menu)=>$menu->children))->pluck('id')->all();
        abort_unless(count(array_diff($features['child'],$validChild))===0,422,'Select parent menus first.');
        unset($data['features']);
        return [$data,$features];
    }
    private function saveFeatures(SubscriptionPlan $plan,array $features): void
    {
        foreach (['module'=>[SubscriptionPlanModule::class,'module_id'],
            'menu'=>[SubscriptionPlanMenu::class,'menu_id'],
            'child'=>[SubscriptionPlanChildMenu::class,'child_menu_id']] as $type=>[$model,$field]) {
            $model::where('subscription_plan_id',$plan->id)->forceDelete();
            foreach ($features[$type] as $id) $model::create([
                'subscription_plan_id'=>$plan->id,'business_category_id'=>$plan->business_category_id,
                $field=>$id,'is_enabled'=>true,'is_active'=>true,'approval_status'=>'Approved'
            ]);
        }
    }
    public function store(Request $request)
    {
        [$data,$features]=$this->input($request);
        DB::transaction(function() use($data,$features) {
            $plan=SubscriptionPlan::create($data+['approval_status'=>'Approved']);
            $this->saveFeatures($plan,$features);
        });
        return redirect()->route('authority.admin.businesses.subscriptions.plans.index')->with('success',t('Plan created.','প্ল্যান তৈরি হয়েছে।'));
    }
    public function update(Request $request,int $record)
    {
        $plan=SubscriptionPlan::findOrFail($record);
        [$data,$features]=$this->input($request,$plan);
        DB::transaction(function()use($plan,$data,$features){$plan->update($data);$this->saveFeatures($plan,$features);});
        return back()->with('success',t('Plan updated.','প্ল্যান আপডেট হয়েছে।'));
    }
}
