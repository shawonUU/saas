<?php

namespace App\Http\Controllers\Public\Business\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\Accounts\Payment;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Models\Public\Business\Admin\Finance\PaymentRequests\FinancePaymentRequest;
use App\Services\Public\Business\Admin\Finance\Payables\VendorPayments\VendorPaymentService;
use App\Services\Public\Business\Admin\Finance\Receivables\Collections\CustomerCollectionService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $r, Access $a)
    {
        $kind = (string) $r->route('kind', 'customer');
        $params = $kind === 'supplier' ? ['finance', 'payables', 'vendor-payments'] : ['finance', 'receivables', 'collections'];
        $v = $a->check($r, ...$params);
        $v['title'] = $kind === 'supplier' ? 'Supplier Payments' : 'Customer Collections';
        $v['kind'] = $kind;
        $v['records'] = Lists::page(app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(Payment::query(),$v['business'],$v['user'])->where('reference_type', $kind === 'supplier' ? 'purchase' : 'order'), $r, ['id' => 'number', 'reference_id' => 'number', 'method' => 'text', 'direction' => 'text', 'amount' => 'number', 'reference_no' => 'text', 'created_at' => 'date']);
        $v['docs'] = $kind === 'supplier' ? app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(Purchase::query(),$v['business'],$v['user'])->posted()->whereNull('deleted_at')->select('purchases.*')->selectRaw('(total-paid-COALESCE((SELECT SUM(ap_credit) FROM purchase_returns WHERE purchase_returns.purchase_id=purchases.id AND purchase_returns.business_id=purchases.business_id),0)) AS current_due')->whereRaw('(total-paid)>COALESCE((SELECT SUM(ap_credit) FROM purchase_returns WHERE purchase_returns.purchase_id=purchases.id AND purchase_returns.business_id=purchases.business_id),0)')->latest()->limit(150)->get() : app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(Order::query(),$v['business'],$v['user'])->whereNull('deleted_at')->whereIn('status', ['confirmed', 'returned'])->select('orders.*')->selectRaw('(total-paid-credited) AS current_due')->whereRaw('paid + credited < total')->latest()->limit(150)->get();

        $v['instructions'] = app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(FinancePaymentRequest::query(),$v['business'],$v['user'])->whereNull('deleted_at')->where('kind',$kind)->latest('id')->paginate(15,['*'],'instruction_page')->withQueryString();
        return view('public.business.admin.retail.payments.index', $v);
    }

    public function store(Request $r, Access $a)
    {
        $kind = (string) $r->route('kind', 'customer');
        $p = $kind === 'supplier' ? ['finance', 'payables', 'vendor-payments'] : ['finance', 'receivables', 'collections'];
        $v = $a->check($r, ...[...$p, 'create']);
        $service = $kind === 'supplier' ? app(VendorPaymentService::class) : app(CustomerCollectionService::class);
        $document = $service->submit($v['business'],$v['user'],$r->all());
        return back()->with('success',$document->posting_status==='posted'?t('Payment posted.','পেমেন্ট পোস্ট হয়েছে।'):t('Payment instruction saved for approval. Balances are unchanged.','পেমেন্ট আবেদন সংরক্ষিত। ব্যালেন্স অপরিবর্তিত আছে।'));
    }
}
