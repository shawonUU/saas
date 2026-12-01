<?php
namespace App\Http\Controllers\Authority\Admin\NavigationManagement\Modules;
use App\Http\Controllers\Controller;
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;

use App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityFeatureEditor;
use Illuminate\Http\Request;
class ModuleController extends Controller
{
    public function index(Request $request)
    {
        $query=AuthorityModule::query();
        if ($request->filled('search')) $query->where('name','like','%'.mb_substr($request->query('search'),0,100).'%');
        return view('authority.admin.navigation-management.modules.index',[
            'records'=>$query->orderBy('sort_order')->paginate(15)->withQueryString()
        ]);
    }
    public function store(Request $request, AuthorityFeatureEditor $editor)
    {
        AuthorityModule::create($editor->data($request,'module')+['approval_status'=>'Approved']);
        return back()->with('success',t('Created.','তৈরি হয়েছে।'));
    }
    public function update(Request $request, int $record, AuthorityFeatureEditor $editor)
    {
        $item=AuthorityModule::findOrFail($record);
        $item->update($editor->data($request,'module',$item));
        return back()->with('success',t('Updated.','আপডেট হয়েছে।'));
    }
    public function destroy(int $record)
    {
        $item=AuthorityModule::findOrFail($record);
        if ($item->menus()->exists()) return back()->withErrors(['delete'=>t('Remove child menus first.','আগে চাইল্ড মেনু সরান।')]);
        $item->update(['is_active'=>false]);
        return back()->with('success',t('Navigation item disabled; existing grants are retained.','নেভিগেশন বন্ধ করা হয়েছে; আগের অনুমতি রাখা হয়েছে।'));
    }
}
