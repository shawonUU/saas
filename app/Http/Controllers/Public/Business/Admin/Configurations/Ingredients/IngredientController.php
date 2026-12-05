<?php

namespace App\Http\Controllers\Public\Business\Admin\Configurations\Ingredients;

use App\Http\Controllers\Controller;
use App\Models\Configurations\Product;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use Illuminate\Http\Request;
use App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService;

class IngredientController extends Controller
{
    public function index(Request $r, Access $a)
    {
        $v = $a->check($r, 'configurations', 'ingredients');
        $v['permissions'] = $a->permissions($v, 'configurations', 'ingredients');
        $b = $v['business'];
        $v['records'] = \App\Services\Public\Business\Admin\Shared\ListPage::page(Product::where('business_id', $b->id)->where('is_ingredient', true)->with('variants')->when($r->filled('search'), fn ($q) => $q->where(fn ($x) => $x->where('name', 'like', '%'.$r->search.'%')->orWhere('sku', 'like', '%'.$r->search.'%')))->orderBy('name'), $r, ['id'=>'number','name'=>'text','sku'=>'text'], 'Ingredients');
        $v['available'] = Product::where('business_id', $b->id)->where('is_active', true)->where('track_stock', true)->where('is_ingredient', false)->whereHas('variants')->orderBy('name')->get();

        $v['catalogPending']=app(CatalogApprovalService::class)->pending($b,'ingredients');
        return view('public.business.admin.configurations.ingredients.index', $v);
    }

    public function store(Request $r, Access $a)
    {
        $v=$a->check($r,'configurations','ingredients',null,'create');$service=app(CatalogApprovalService::class);
        $doc=$service->submit($v['business'],$v['user'],'ingredients','create',$r->validate(['product_id'=>'required|integer']));
        return back()->with('success',$service->message($doc));
    }
    public function destroy(Request $r,string $business,int $record,Access $a)
    {
        $v=$a->check($r,'configurations','ingredients',null,'delete');$service=app(CatalogApprovalService::class);
        $doc=$service->submit($v['business'],$v['user'],'ingredients','delete',[],$record);
        return back()->with('success',$service->message($doc));
    }
}
