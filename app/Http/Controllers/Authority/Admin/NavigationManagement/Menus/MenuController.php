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
        $query=AuthorityMenu::query()->orderBy('sort_order');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'name'=>['textAny',['name','name_bn']],
            'slug'=>['text','slug'],'status'=>['bool','is_active']
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'Menu'],'name_bn'=>['label'=>'Bangla Name'],
            'slug'=>['label'=>'Slug'],'is_active'=>['label'=>'Active']
        ],'Authority Menus'))return $response;
        return view('authority.admin.navigation-management.menus.index',[
            'records'=>$query->paginate($list->perPage($request))->withQueryString(),
            'modules'=>AuthorityModule::orderBy('sort_order')->get()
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
