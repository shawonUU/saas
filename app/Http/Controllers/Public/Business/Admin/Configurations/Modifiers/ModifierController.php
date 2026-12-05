<?php

namespace App\Http\Controllers\Public\Business\Admin\Configurations\Modifiers;

use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Models\Configurations\Product;
use App\Models\Public\Business\Admin\Configurations\Modifiers\Modifier;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ModifierController extends Controller
{
    public function index(Request $request, string $business, Access $access): View
    {
        $context = $access->check($request, 'configurations', 'modifiers');
        $tenant = $context['business'];
        $filters = $request->validate(['search' => 'nullable|string|max:100']);
        $context['permissions'] = $access->permissions($context, 'configurations', 'modifiers');
        $context['search'] = trim($filters['search'] ?? '');
        $columnFilters = $request->query('f', []);
        $columnFilters = is_array($columnFilters) ? $columnFilters : [];
        $label = trim(mb_substr(is_scalar($columnFilters['label'] ?? null) ? (string)$columnFilters['label'] : '', 0, 100));
        $context['records'] = \App\Services\Public\Business\Admin\Shared\ListPage::page(Modifier::where('business_id', $tenant->id)->with('product')
            ->when($context['search'], fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$search.'%')->orWhere('name_bn', 'like', '%'.$search.'%')))
            ->when($label !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$label.'%')
                ->orWhere('name_bn', 'like', '%'.$label.'%')))
            ->orderBy('name'), $request, ['id'=>'number','name'=>'text','product_id'=>'number','price'=>'number','is_active'=>'number'], 'Food Modifiers');
        $context['products'] = Product::where('business_id', $tenant->id)->where('is_ingredient', false)->orderBy('name')->get();

        $context['pendingChanges']=app(MasterDataApprovalService::class)->pendingChanges($tenant,'modifiers',$context['records']->pluck('id')->all());
        return view('public.business.admin.configurations.modifiers.index', $context);
    }

    public function store(Request $request, string $business, Access $access, MasterDataApprovalService $service): RedirectResponse
    {
        $ctx=$access->check($request,'configurations','modifiers',null,'create');
        $doc=$service->submit($ctx['business'],$ctx['user'],'modifiers','create',$request->all());
        return redirect()->route('business.admin.configurations.modifiers.index',['business'=>$business])->with('success',$service->message($doc));
    }
    public function update(Request $request, string $business, int $record, Access $access, MasterDataApprovalService $service): RedirectResponse
    {
        $ctx=$access->check($request,'configurations','modifiers',null,'update');
        $doc=$service->submit($ctx['business'],$ctx['user'],'modifiers','update',$request->all(),$record);
        return back()->with('success',$service->message($doc));
    }
    public function destroy(Request $request, string $business, int $record, Access $access, MasterDataApprovalService $service): RedirectResponse
    {
        $ctx=$access->check($request,'configurations','modifiers',null,'delete');
        $doc=$service->submit($ctx['business'],$ctx['user'],'modifiers','delete',[],$record);
        return back()->with('success',$service->message($doc));
    }
}
