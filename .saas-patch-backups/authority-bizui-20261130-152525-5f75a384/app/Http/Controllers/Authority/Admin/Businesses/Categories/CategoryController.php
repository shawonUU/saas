<?php
namespace App\Http\Controllers\Authority\Admin\Businesses\Categories;
use App\Http\Controllers\Controller;
use App\Models\BusinessCategory;
use App\Services\BusinessSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $q=BusinessCategory::withCount('businesses');
        if ($request->filled('search')) $q->where('name','like','%'.mb_substr($request->query('search'),0,100).'%');
        return view('authority.admin.businesses.categories.index',['records'=>$q->orderBy('name')->paginate(15)->withQueryString()]);
    }
    private function data(Request $request,?BusinessCategory $item=null): array
    {
        return $request->validate(['name'=>['required','string','max:150'],'name_bn'=>['nullable','string','max:150'],
            'slug'=>['required','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/','max:100',Rule::unique('business_categories','slug')->ignore($item?->id)],
            'is_active'=>['required','boolean']]);
    }
    public function store(Request $request,BusinessSubscriptionService $service)
    {
        $data=$this->data($request);
        $cat=BusinessCategory::create($data+['approval_status'=>'Approved']);
        $service->syncBasicPlan($cat);
        return back()->with('success',t('Category created.','ক্যাটাগরি তৈরি হয়েছে।'));
    }
    public function update(Request $request,int $record,BusinessSubscriptionService $service)
    {
        $cat=BusinessCategory::findOrFail($record);
        $data=$this->data($request,$cat);
        if ($data['slug']!==$cat->slug && $cat->businesses()->exists()) return back()->withErrors(['slug'=>t('Cannot rename a category already used by businesses.','বিজনেসে ব্যবহৃত ক্যাটাগরির স্লাগ বদলানো যাবে না।')]);
        $cat->update($data);
        $service->syncBasicPlan($cat);
        return back()->with('success',t('Category updated.','ক্যাটাগরি আপডেট হয়েছে।'));
    }
    public function destroy(int $record)
    {
        $cat=BusinessCategory::findOrFail($record);
        if ($cat->businesses()->exists()) return back()->withErrors(['category'=>t('Category has businesses.','এই ক্যাটাগরিতে বিজনেস আছে।')]);
        $cat->update(['is_active'=>false]);
        return back()->with('success',t('Category disabled.','ক্যাটাগরি নিষ্ক্রিয় হয়েছে।'));
    }
}
