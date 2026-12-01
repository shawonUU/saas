<?php
namespace App\Http\Controllers\Authority\Admin\NavigationManagement\ChildMenus;
use App\Http\Controllers\Controller;
use App\Models\Authority\Admin\NavigationManagement\ChildMenus\AuthorityChildMenu;
use App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu;
use App\Services\Authority\Admin\Settings\NavigationManagement\AuthorityFeatureEditor;
use Illuminate\Http\Request;
class ChildMenuController extends Controller
{
    public function index(Request $request)
    {
        $query=AuthorityChildMenu::query()->orderBy('sort_order');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'id'=>['number','id'],'name'=>['textAny',['name','name_bn']],
            'slug'=>['text','slug'],'status'=>['bool','is_active']
        ]);
        if($response=$list->export($query,$request,[
            'id'=>['label'=>'ID'],'name'=>['label'=>'Child Menu'],'name_bn'=>['label'=>'Bangla Name'],
            'slug'=>['label'=>'Slug'],'is_active'=>['label'=>'Active']
        ],'Authority Child Menus'))return $response;
        return view('authority.admin.navigation-management.child-menus.index',[
            'records'=>$query->paginate($list->perPage($request))->withQueryString(),
            'menus'=>AuthorityMenu::with('module')->orderBy('sort_order')->get()
        ]);
    }
    public function store(Request $request, AuthorityFeatureEditor $editor)
    {
        AuthorityChildMenu::create($editor->data($request,'child')+['approval_status'=>'Approved']);
        return back()->with('success',t('Created.','তৈরি হয়েছে।'));
    }
    public function update(Request $request, int $record, AuthorityFeatureEditor $editor)
    {
        $item=AuthorityChildMenu::findOrFail($record);
        $item->update($editor->data($request,'child',$item));
        return back()->with('success',t('Updated.','আপডেট হয়েছে।'));
    }
    public function destroy(int $record)
    {
        $item=AuthorityChildMenu::findOrFail($record);

        $item->update(['is_active'=>false]);
        return back()->with('success',t('Navigation item disabled; existing grants are retained.','নেভিগেশন বন্ধ করা হয়েছে; আগের অনুমতি রাখা হয়েছে।'));
    }
}
