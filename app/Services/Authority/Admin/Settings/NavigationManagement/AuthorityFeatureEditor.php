<?php
namespace App\Services\Authority\Admin\Settings\NavigationManagement;
use App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule;
use App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu;
use App\Models\Authority\Admin\NavigationManagement\ChildMenus\AuthorityChildMenu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthorityFeatureEditor
{
    public function data(Request $request, string $type, ?object $current = null): array
    {
        $table=match($type) {'module'=>'authority_modules','menu'=>'authority_menus','child'=>'authority_child_menus'};
        $slug=trim(strtolower((string)$request->input('slug')));
        $request->merge(['slug'=>$slug]);
        $rule=Rule::unique($table,'slug');
        if ($type==='menu') $rule->where('module_id',$request->input('module_id'));
        if ($type==='child') $rule->where('menu_id',$request->input('menu_id'));
        if ($current) $rule->ignore($current->id);
        $data=$request->validate([
            'name'=>['required','string','max:150'], 'name_bn'=>['nullable','string','max:150'],
            'slug'=>['required','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/','max:100',$rule],
            'icon'=>['nullable','string','max:80'], 'sort_order'=>['nullable','integer','min:0','max:10000'],
            'is_active'=>['required','boolean'],
            'module_id'=>[$type==='menu'?'required':'nullable','integer',Rule::exists('authority_modules','id')->where('is_active',1)->whereNull('deleted_at')],
            'menu_id'=>[$type==='child'?'required':'nullable','integer',Rule::exists('authority_menus','id')->where('is_active',1)->whereNull('deleted_at')],
            'route_name'=>['nullable','string','max:200','regex:/^[a-zA-Z0-9._-]+$/'],
        ]);
        if ($current && ($current->slug!==$data['slug']
            || ($type==='menu' && (int)$current->module_id!==(int)$data['module_id'])
            || ($type==='child' && (int)$current->menu_id!==(int)$data['menu_id']))) {
            throw ValidationException::withMessages(['slug'=>t('Existing navigation slug and parent cannot change; routes and grants depend on them.','বিদ্যমান নেভিগেশনের স্লাগ ও প্যারেন্ট পরিবর্তন করা যাবে না।')]);
        }
        if (!empty($data['route_name']) && !Route::has($data['route_name'])) {
            throw ValidationException::withMessages(['route_name'=>t('Route name must exist in Laravel.','লারাভেলে রুট নেম থাকতে হবে।')]);
        }
        if ($type==='child' && !AuthorityMenu::whereKey($data['menu_id'])->exists()) abort(422);
        return array_intersect_key($data,array_fill_keys(match($type) {
            'module'=>['name','name_bn','slug','icon','sort_order','is_active'],
            'menu'=>['name','name_bn','slug','icon','sort_order','is_active','module_id','route_name'],
            'child'=>['name','name_bn','slug','icon','sort_order','is_active','menu_id','route_name'],
        },true));
    }
}
