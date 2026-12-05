<?php

namespace App\Http\Controllers\Public\Business\Admin\Configurations\Products;

use App\Http\Controllers\Controller;
use App\Models\Configurations\KitchenStation;
use App\Models\Configurations\Product;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Approval\CatalogApprovalService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    private function reference($business)
    {
        return ['categories' => DB::table('config_categories')->where('approval_status','Approved')->whereNull('deleted_at')->where('business_id', $business->id)->where('is_active', true)->orderBy('name')->get(),
            'subcategories' => DB::table('config_sub_categories')->where('approval_status','Approved')->whereNull('deleted_at')->where('business_id', $business->id)->where('is_active', true)->orderBy('name')->get(),
            'brands' => DB::table('config_brands')->where('approval_status','Approved')->whereNull('deleted_at')->where('business_id', $business->id)->where('is_active', true)->orderBy('name')->get(),
            'sizes' => DB::table('config_sizes')->where('approval_status','Approved')->whereNull('deleted_at')->where('business_id', $business->id)->where('is_active', true)->orderBy('name')->get(),
            'colors' => DB::table('config_colors')->where('approval_status','Approved')->whereNull('deleted_at')->where('business_id', $business->id)->where('is_active', true)->orderBy('name')->get(),
            'units' => DB::table('config_units')->where('approval_status','Approved')->whereNull('deleted_at')->where('business_id', $business->id)->where('is_active', true)->orderBy('name')->get(),
            'isRestaurant' => $business->category?->slug === 'restaurant',
            'kitchenStations' => KitchenStation::where('business_id', $business->id)->where('is_active', true)->where('approval_status', 'Approved')->orderBy('name')->get()];
    }

    public function index(Request $r, Access $a)
    {
        $v = $a->check($r, 'configurations', 'products');
        $b = $v['business'];
        $branches=app(\App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess::class);
        if($branches->multiple($b)&&(!$branches->global($b,$v['user'])||!$branches->current($b)?->is_default))return redirect()->route('business.admin.configurations.products.branch-settings.index');
        $v['records'] = Lists::page(Product::where('business_id', $b->id)->withCount('variants'), $r, ['id' => 'number', 'sku' => 'text', 'barcode' => 'text', 'name' => 'text', 'price' => 'number', 'cost' => 'number', 'is_active' => 'number', 'created_at' => 'date']);
        $v['title'] = 'Products';
        $v['catalogPending']=app(CatalogApprovalService::class)->pending($b,'products');
        $latest=DB::table('catalog_change_requests')->where('business_id',$b->id)->where('scope','products')->whereIn('record_id',$v['records']->pluck('id'))->groupBy('record_id')->selectRaw('MAX(id)');
        $v['catalogStatuses']=DB::table('catalog_change_requests')->where('business_id',$b->id)->whereIn('id',$latest)->get(['record_id','approval_status','operation'])->keyBy('record_id');

        return view('public.business.admin.configurations.products.manage.index', $v);
    }

    public function create(Request $r, Access $a)
    {
        $v = $a->check($r, 'configurations', 'products');

        return $this->form($v);
    }

    private function form($v, ?Product $record = null)
    {
        $v = array_merge($v, $this->reference($v['business']));
        $v['record'] = $record;
        $v['title'] = $record ? 'Edit Product' : 'New Product';

        return view('public.business.admin.configurations.products.manage.form', $v);
    }

    public function edit(Request $r, string $business, int $record, Access $a)
    {
        $v = $a->check($r, 'configurations', 'products');
        $product = Product::where('business_id', $v['business']->id)->with('variants')->findOrFail($record);

        return $this->form($v, $product);
    }

    public function store(Request $r, Access $a)
    {
        $v=$a->check($r,'configurations','products',null,'create');$service=app(CatalogApprovalService::class);
        $doc=$service->submit($v['business'],$v['user'],'products','create',$r->all());
        return redirect()->route('business.admin.configurations.products.index')->with('success',$service->message($doc));
    }
    public function update(Request $r,string $business,int $record,Access $a)
    {
        $v=$a->check($r,'configurations','products',null,'update');$service=app(CatalogApprovalService::class);
        $doc=$service->submit($v['business'],$v['user'],'products','update',$r->all(),$record);
        return redirect()->route('business.admin.configurations.products.index')->with('success',$service->message($doc));
    }
    public function destroy(Request $r,string $business,int $record,Access $a)
    {
        $v=$a->check($r,'configurations','products',null,'delete');$service=app(CatalogApprovalService::class);
        $doc=$service->submit($v['business'],$v['user'],'products','delete',[],$record);
        return back()->with('success',$service->message($doc));
    }
}
