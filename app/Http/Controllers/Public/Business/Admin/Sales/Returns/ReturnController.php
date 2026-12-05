<?php

namespace App\Http\Controllers\Public\Business\Admin\Sales\Returns;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Sales\Returns\SalesReturnApprovalService;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;

class ReturnController extends Controller
{
    public function index(Request $r, Access $a)
    {
        $v = $a->check($r, 'sales', 'returns');
        $v['title'] = 'Sales Returns';
        $v['records'] = Lists::page(app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(SaleReturn::query(),$v['business'],$v['user'])->whereNull('deleted_at'), $r, ['id' => 'number', 'order_id' => 'number', 'amount' => 'number', 'refunded' => 'number','approval_status'=>'text','posting_status'=>'text', 'reason' => 'text', 'created_at' => 'date']);

        $v['refundRequests']=app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(\App\Models\Public\Business\Admin\Sales\Orders\SaleActionRequest::query(),$v['business'],$v['user'])->where('kind','refund')->whereNull('deleted_at')->latest('id')->limit(30)->get();
        return view('public.business.admin.sales.returns.index', $v);
    }

    public function create(Request $r, Access $a)
    {
        $v = $a->check($r, 'sales', 'returns', null, 'create');
        $v['title'] = 'New Sales Return';
        $v['orders'] = app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->scope(Order::query(),$v['business'],$v['user'])->with(['items' => fn ($q) => $q->where(fn ($x) => $x->whereNull('kitchen_status')->orWhere('kitchen_status', '!=', 'void'))->with('variant.product')])->where('business_id', $v['business']->id)->where('status', 'confirmed')->latest()->limit(200)->get();

        return view('public.business.admin.sales.returns.form', $v);
    }

    public function store(Request $r, Access $a, SalesReturnApprovalService $service)
    {
        $v = $a->check($r, 'sales', 'returns', null, 'create');
        $data = $r->validate(['request_key'=>'required|uuid','order_id' => 'required|integer', 'reason' => 'nullable|string|max:255', 'items' => 'required|array|min:1|max:100', 'items.*.order_item_id' => 'required|integer|distinct', 'items.*.quantity' => 'required|numeric|min:0']);
        $record=$service->submit($v['business'],$v['user'],$data);

        return redirect()->route('business.admin.sales.returns.index')->with('success', $record->posting_status==='posted'?t('Return posted. Stock and accounts updated.', 'রিটার্ন পোস্ট হয়েছে। স্টক ও হিসাব আপডেট।'):t('Return saved for approval; stock and accounts unchanged.','রিটার্ন অনুমোদনের জন্য সংরক্ষিত; স্টক ও হিসাব অপরিবর্তিত।'));
    }
}
