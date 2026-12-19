<?php

namespace App\Http\Controllers\Public\Business\Admin\Inventory\PoReceive;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrder;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Services\Public\Business\Admin\Inventory\PoReceive\PoReceiveService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PoReceiveController extends Controller
{
    public function index(Request $request, Access $access, DocumentLocation $locations): View
    {
        $context = $access->check($request, 'inventory', 'po-receive');
        $business = $context['business'];
        $context['title'] = t('PO Receive', 'ক্রয় আদেশ গ্রহণ');
        $context['permissions'] = $access->permissions($context, 'inventory', 'po-receive');
        $context['canStockIn'] = (bool) $context['modules']->firstWhere('slug', 'inventory')?->menus->contains('slug', 'stock-in');
        $query = $locations->scope(PurchaseOrder::query(), $business, $context['user'])
            ->whereNull('deleted_at')->where('approval_status', 'Approved')
            ->whereIn('status', ['approved', 'partially_received', 'partial', 'received'])
            ->with(['warehouse' => fn ($q) => $q->where('business_id', $business->id)])
            ->withSum(['items as total_ordered' => fn ($q) => $q->where('business_id', $business->id)->whereNull('deleted_at')], 'quantity')
            ->withSum(['items as total_received' => fn ($q) => $q->where('business_id', $business->id)->whereNull('deleted_at')], 'received_quantity');
        $status = is_scalar($request->input('status')) ? (string) $request->input('status') : '';
        $context['statusFilter'] = in_array($status, ['all', 'partial', 'received'], true) ? $status : 'open';
        if ($context['statusFilter'] === 'open') $query->whereIn('status', ['approved', 'partially_received', 'partial']);
        elseif ($context['statusFilter'] === 'partial') $query->whereIn('status', ['partially_received', 'partial']);
        elseif ($context['statusFilter'] !== 'all') $query->where('status', $context['statusFilter']);
        $search = trim(is_scalar($request->input('q')) ? (string) $request->input('q') : '');
        if ($search !== '') $query->where('po_no', 'like', '%'.$search.'%');
        $context['records'] = Lists::page($query, $request, [
            'po_no' => 'text', 'status' => 'text', 'total' => 'number', 'created_at' => 'date',
        ]);
        $context['suppliers'] = DB::table('config_suppliers')->where('business_id', $business->id)
            ->whereIn('id', $context['records']->getCollection()->pluck('supplier_id')->filter()->unique())
            ->get(['id', 'name', 'name_bn'])->keyBy('id');

        return view('public.business.admin.inventory.po-receive.index', $context);
    }

    public function show(Request $request, string $business, int $record, Access $access,
        DocumentLocation $locations, PoReceiveService $service): View
    {
        $context = $access->check($request, 'inventory', 'po-receive');
        $tenant = $context['business'];
        $context['title'] = t('Receive purchase order', 'ক্রয় আদেশের পণ্য গ্রহণ');
        $context['permissions'] = $access->permissions($context, 'inventory', 'po-receive');
        $po = $locations->scope(PurchaseOrder::query(), $tenant, $context['user'])
            ->whereNull('deleted_at')->where('approval_status', 'Approved')->whereIn('status', ['approved', 'partially_received', 'partial', 'received'])
            ->with([
                'warehouse' => fn ($q) => $q->where('business_id', $tenant->id),
                'items' => fn ($q) => $q->where('business_id', $tenant->id)->whereNull('deleted_at')->orderBy('id'),
                'items.variant' => fn ($q) => $q->where('business_id', $tenant->id),
                'items.variant.product' => fn ($q) => $q->where('business_id', $tenant->id)->withTrashed(),
            ])->findOrFail($record);
        $context['po'] = $po;
        $context['supplier'] = DB::table('config_suppliers')->where('business_id', $tenant->id)->where('id', $po->supplier_id)->first(['name', 'name_bn']);
        $context['pending'] = $service->pendingQuantities($tenant, $po);
        $context['available'] = $po->items->mapWithKeys(fn ($line) => [$line->id => max(0, round(
            (float) $line->quantity - (float) $line->received_quantity - (float) ($context['pending'][$line->id] ?? 0), 3
        ))])->all();
        $context['canReceive'] = $context['permissions']['create'] && in_array($po->status, ['approved', 'partially_received', 'partial'], true)
            && array_sum($context['available']) > 0;
        $context['receipts'] = $locations->scope(Purchase::query(), $tenant, $context['user'])
            ->where('purchase_order_id', $po->id)->where('warehouse_id', $po->warehouse_id)->whereNull('deleted_at')
            ->with(['items' => fn ($q) => $q->where('business_id', $tenant->id)->whereNull('deleted_at')])
            ->latest('id')->paginate(15, ['*'], 'receipts_page');

        return view('public.business.admin.inventory.po-receive.show', $context);
    }

    public function store(Request $request, string $business, int $record, Access $access,
        PoReceiveService $service): RedirectResponse
    {
        $context = $access->check($request, 'inventory', 'po-receive', null, 'create');
        $receipt = $service->create($context['business'], $request->all(), $context['user'], $record);

        return redirect()->route('business.admin.inventory.po-receive.show', ['business' => $context['businessKey'], 'record' => $record])
            ->with('success', $receipt->posting_status === 'posted'
                ? t('Receipt posted. Inventory and supplier payable have been updated.', 'রসিদ পোস্ট হয়েছে। মজুত ও সরবরাহকারীর পাওনা আপডেট হয়েছে।')
                : t('Receipt submitted for approval. Its quantities are reserved until a decision is made.', 'রসিদ অনুমোদনের জন্য জমা হয়েছে। সিদ্ধান্ত না হওয়া পর্যন্ত এর পরিমাণ সংরক্ষিত থাকবে।'));
    }
}
