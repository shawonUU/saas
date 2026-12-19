<?php

namespace App\Http\Controllers\Public\Business\Admin\Logistics\Cod\CodCollection;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Finance\PaymentRequests\FinancePaymentRequest;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Logistics\Cod\CodCollection\CodCollectionService;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;

class CodCollectionController extends Controller
{
    public function index(Request $request, Access $access, DeliveryWorkflow $workflow)
    {
        $context = $access->check($request, 'logistics', 'cod', 'cod-collection');
        $data = $request->validate(['q' => 'nullable|string|max:100', 'order_id' => 'nullable|integer|min:1', 'show' => 'nullable|in:due,all']);
        $query = $workflow->query($context['business'], $context['user'])->where('delivery_status', 'delivered');
        if (!empty($data['order_id'])) $query->whereKey((int) $data['order_id']);
        if (!empty($data['q'])) {
            $term = trim($data['q']);
            $query->where(fn ($q) => $q->where('order_no', 'like', '%'.$term.'%')->orWhere('customer_name', 'like', '%'.$term.'%')
                ->orWhere('courier_name', 'like', '%'.$term.'%')->orWhere('tracking_number', 'like', '%'.$term.'%'));
        }
        $context['summary'] = (clone $query)->selectRaw('COUNT(*) AS count_orders, SUM(total) AS total, SUM(paid) AS paid, SUM(credited) AS credited')
            ->selectRaw('SUM(CASE WHEN total > COALESCE(paid,0) + COALESCE(credited,0) THEN total - COALESCE(paid,0) - COALESCE(credited,0) ELSE 0 END) AS due')->first();
        if (($data['show'] ?? 'due') === 'due') $query->whereRaw('total > COALESCE(paid,0) + COALESCE(credited,0)');
        $context['records'] = Lists::page($query, $request, [
            'id' => 'number', 'order_no' => 'text', 'customer_name' => 'text', 'courier_name' => 'text',
            'tracking_number' => 'text', 'total' => 'number', 'paid' => 'number', 'credited' => 'number', 'delivered_at' => 'date',
        ]);
        $ids = $context['records']->pluck('id');
        $context['pending'] = FinancePaymentRequest::where('business_id', $context['business']->id)
            ->where('kind', 'customer')->whereIn('document_id', $ids)->whereNull('deleted_at')
            ->where('approval_status', 'Pending')->get()->keyBy('document_id');
        $visibleIds = $workflow->query($context['business'], $context['user'])->where('delivery_status', 'delivered')->select('orders.id');
        $context['instructions'] = app(SalesLocation::class)->scope(FinancePaymentRequest::query(), $context['business'], $context['user'])
            ->where('kind', 'customer')->whereIn('document_id', $visibleIds)->whereNull('deleted_at')
            ->when(!empty($data['order_id']), fn ($q) => $q->where('document_id', $data['order_id']))
            ->latest('id')->paginate(10, ['*'], 'receipt_page')->withQueryString();
        $finance = $context['modules']->firstWhere('slug', 'finance')?->menus->firstWhere('slug', 'receivables')?->children->contains('slug', 'collections');
        $context['canCollect'] = $finance
            && ($access->permissions($context, 'logistics', 'cod', 'cod-collection')['create'] ?? false)
            && ($access->permissions($context, 'finance', 'receivables', 'collections')['create'] ?? false);
        return view('public.business.admin.logistics.cod.cod-collection.index', $context);
    }

    public function store(Request $request, Access $access, CodCollectionService $service)
    {
        $context = $access->check($request, 'logistics', 'cod', 'cod-collection', 'create');
        $access->check($request, 'finance', 'receivables', 'collections', 'create');
        $data = $request->validate([
            'request_key' => 'required|uuid', 'document_id' => 'required|integer|min:1',
            'amount' => 'required|numeric|decimal:0,2|gt:0|max:99999999',
            'method' => 'required|in:cash,bank', 'reference_no' => 'required|string|max:255',
        ]);
        $document = $service->submit($context['business'], $context['user'], $data);
        return back()->with('success', $document->posting_status === 'posted'
            ? t('Collection posted to the existing customer and cash/bank ledgers.', 'আদায় কাস্টমার ও নগদ/ব্যাংকের বিদ্যমান হিসাবে পোস্ট হয়েছে।')
            : t('Collection submitted for Finance approval. No money has been recorded yet.', 'আদায় ফাইন্যান্সের অনুমোদনের জন্য জমা হয়েছে। এখনো টাকা হিসাবে যোগ হয়নি।'));
    }
}
