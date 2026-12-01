<?php
namespace App\Http\Controllers\Authority\Admin\NavigationManagement\Menus;
use App\Http\Controllers\Controller;
use App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu;
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;
use App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityFeatureEditor;
use Illuminate\Http\Request;
class MenuController extends Controller
{
    public function index(Request $request)
    {
        $query=AuthorityMenu::query();
        if ($request->filled('search')) $query->where('name','like','%'.mb_substr($request->query('search'),0,100).'%');
        return view('authority.admin.navigation-management.menus.index',[
            'records'=>$query->orderBy('sort_order')->paginate(15)->withQueryString(),'modules'=>AuthorityModule::orderBy('sort_order')->get()
        ]);
    }
    public function store(Request $request, AuthorityFeatureEditor $editor)
    {
        AuthorityMenu::create($editor->data($request,'menu')+['approval_status'=>'Approved']);
        return back()->with('success',t('Created.','তৈরি হয়েছে।'));
    }
    public function update(Request $request, int $record, AuthorityFeatureEditor $editor)
    {
        $item=AuthorityMenu::findOrFail($record);
        $item->update($editor->data($request,'menu',$item));
        return back()->with('success',t('Updated.','আপডেট হয়েছে।'));
    }
    public function destroy(int $record)
    {
        $item=AuthorityMenu::findOrFail($record);
        if ($item->children()->exists()) return back()->withErrors(['delete'=>t('Remove child pages first.','আগে চাইল্ড পেজ সরান।')]);
        $item->update(['is_active'=>false]);
        return back()->with('success',t('Navigation item disabled; existing grants are retained.','নেভিগেশন বন্ধ করা হয়েছে; আগের অনুমতি রাখা হয়েছে।'));
    }
}
