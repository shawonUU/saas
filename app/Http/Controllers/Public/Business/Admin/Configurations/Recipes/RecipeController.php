<?php

namespace App\Http\Controllers\Public\Business\Admin\Configurations\Recipes;

use App\Http\Controllers\Controller;
use App\Models\Configurations\RecipeItem;
use App\Models\Configurations\Variant;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService;

class RecipeController extends Controller
{
    private function variants($b, bool $ingredient)
    {
        return Variant::where('business_id', $b->id)->where('is_active', true)->whereHas('product', fn ($q) => $q->where('business_id', $b->id)->where('is_active', true)->where('is_ingredient', $ingredient)->when($ingredient, fn ($x) => $x->where('track_stock', true)));
    }

    public function index(Request $r, Access $a)
    {
        $v = $a->check($r, 'configurations', 'recipes');
        $v['permissions'] = $a->permissions($v, 'configurations', 'recipes');
        $b = $v['business'];
        $v['foods'] = $this->variants($b, false)->with('product')->orderBy('sku')->get();
        $v['ingredients'] = $this->variants($b, true)->with('product')->orderBy('sku')->get();
        $v['selected'] = (int) $r->query('food', 0);
        $allRecipeRows = RecipeItem::where('business_id', $b->id)->where('food_variant_id', $v['selected'])->with(['ingredient.product', 'food.product'])->orderBy('id');
        $v['cost'] = (clone $allRecipeRows)->get()->sum(fn ($row) => (float) $row->quantity * (float) ($row->ingredient?->cost ?? 0));
        $v['records'] = \App\Services\Public\Business\Admin\Shared\ListPage::page($allRecipeRows, $r, ['id'=>'number','ingredient_variant_id'=>'number','quantity'=>'number','food_variant_id'=>'number'], 'Recipe Ingredients');
        $v['units'] = DB::table('config_units')->where('business_id', $b->id)->where('approval_status','Approved')->where('is_active',true)->whereNull('deleted_at')->pluck('name', 'id');

        $v['catalogPending']=app(CatalogApprovalService::class)->pending($b,'recipes');
        return view('public.business.admin.configurations.recipes.index', $v);
    }

    private function save(Request $r,array $v,?int $id=null)
    {
        $service=app(CatalogApprovalService::class);
        $data=$r->validate(['food_variant_id'=>'required|integer','ingredient_variant_id'=>'required|integer','quantity'=>'required|numeric|min:0.001|max:99999999|decimal:0,3']);
        $doc=$service->submit($v['business'],$v['user'],'recipes',$id?'update':'create',$data,$id);
        return redirect()->route('business.admin.configurations.recipes.index',['business'=>$r->route('business'),'food'=>$data['food_variant_id']])->with('success',$service->message($doc));
    }
    public function store(Request $r,Access $a)
    {
        return $this->save($r,$a->check($r,'configurations','recipes',null,'create'));
    }
    public function update(Request $r,string $business,int $record,Access $a)
    {
        return $this->save($r,$a->check($r,'configurations','recipes',null,'update'),$record);
    }
    public function destroy(Request $r,string $business,int $record,Access $a)
    {
        $v=$a->check($r,'configurations','recipes',null,'delete');$service=app(CatalogApprovalService::class);
        $doc=$service->submit($v['business'],$v['user'],'recipes','delete',[],$record);
        return back()->with('success',$service->message($doc));
    }
}
