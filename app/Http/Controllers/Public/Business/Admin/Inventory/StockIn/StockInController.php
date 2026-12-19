<?php

namespace App\Http\Controllers\Public\Business\Admin\Inventory\StockIn;

use App\Http\Controllers\Controller;
use App\Models\Configurations\Variant;
use App\Models\Public\Business\Admin\Inventory\StockIn\StockInReceipt;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\DocumentLocation;
use App\Services\Public\Business\Admin\Inventory\StockIn\StockInService;
use App\Services\Public\Business\Admin\Shared\ListPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StockInController extends Controller
{
    public function index(Request $request, Access $access, DocumentLocation $locations): View
    {
        $context = $access->check($request, 'inventory', 'stock-in');
        $business = $context['business'];
        $actor = $context['user'];
        $context['title'] = t('Stock In', 'স্টক ইন');
        $context['permissions'] = $access->permissions($context, 'inventory', 'stock-in');
        $context['canViewPoReceive'] = (bool) $context['modules']->firstWhere('slug', 'inventory')?->menus->contains('slug', 'po-receive');
        $purchaseMenus = $context['modules']->firstWhere('slug', 'purchase')?->menus;
        $context['canViewReceipts'] = (bool) $purchaseMenus?->contains('slug', 'receiving');
        $context['canReceivePurchase'] = $context['canViewReceipts']
            && $access->permissions($context, 'purchase', 'receiving')['create'];
        $context['canReceiveOrder'] = $context['canReceivePurchase']
            && $purchaseMenus->contains('slug', 'purchase-orders');

        $query = $locations->scope(StockInReceipt::query(), $business, $actor)
            ->whereNull('deleted_at')
            ->with([
                'warehouse' => fn ($q) => $q->where('business_id', $business->id),
                'items' => fn ($q) => $q->where('business_id', $business->id)->whereNull('deleted_at'),
                'items.variant' => fn ($q) => $q->where('business_id', $business->id),
                'items.variant.product' => fn ($q) => $q->where('business_id', $business->id)->withTrashed(),
            ])->latest('id');
        $postingStatus = $request->input('f.posting_status');
        if (in_array($postingStatus, ['not_posted', 'posting', 'posted'], true)) {
            $query->where('posting_status', $postingStatus);
        }
        $context['records'] = ListPage::page($query, $request, [
            'code' => 'text', 'reference' => 'text', 'type' => 'text', 'total' => 'number',
            'approval_status' => 'text', 'posting_status' => 'choice', 'created_at' => 'date',
        ], 'Direct Stock Receipts');

        if ($context['permissions']['create']) {
            $context['warehouses'] = $locations->choices($business, $actor)->get();
            $products = fn ($q) => $q->where('business_id', $business->id)->where('is_active', true)
                ->where('approval_status', 'Approved')->where('track_stock', true);
            $context['variants'] = Variant::where('business_id', $business->id)->whereNull('deleted_at')
                ->where('is_active', true)->where('approval_status', 'Approved')
                ->whereHas('product', $products)->with(['product' => $products])
                ->orderBy('sku')->get(['id', 'sku', 'cost', 'product_id']);
        }

        return view('public.business.admin.inventory.stock-in.index', $context);
    }

    public function store(Request $request, Access $access, StockInService $service): RedirectResponse
    {
        $context = $access->check($request, 'inventory', 'stock-in', null, 'create');
        $receipt = $service->submit($context['business'], $context['user'],
            $request->all());

        return redirect()->route('business.admin.inventory.stock-in.index', ['business' => $context['businessKey']])
            ->with('success', $receipt->posting_status === 'posted'
                ? t('Receipt posted and stock updated.', 'রসিদ পোস্ট হয়েছে এবং স্টক বেড়েছে।')
                : t('Receipt submitted for approval. Stock and accounts update after approval.', 'রসিদ অনুমোদনের জন্য জমা হয়েছে। অনুমোদনের পরে মজুত ও হিসাব আপডেট হবে।').' '.$receipt->code);
    }
}
