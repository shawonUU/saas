<?php

namespace App\Http\Controllers\Public\Business\Admin\Finance\Receivables\CustomerDues;

use App\Http\Controllers\Controller;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;
use App\Services\Public\Business\Admin\Finance\FinanceReportScope;

class CustomerDuesController extends Controller
{
    public function dues(Request $r, Access $a, FinanceReportScope $scope)
    {
        $v = $a->check($r, 'finance', 'receivables', 'customer-dues');
        $v['title'] = t('Customer Dues','কাস্টমারের বকেয়া');
        $v['financeScope']=$scope->resolve($r,$v['business'],$v['user']);
        $v['records'] = Lists::page($scope->apply(Order::where('business_id',$v['business']->id)->whereNull('deleted_at'),$v['financeScope'],'orders.branch_id')->whereIn('status', ['confirmed', 'returned'])->where(fn($q)=>$q->whereNull('posting_status')->orWhere(fn($p)=>$p->where('posting_status','posted')->where('approval_status','Approved')))->whereRaw('paid + credited < total'), $r, ['id' => 'number', 'branch_id' => 'number', 'order_no' => 'text', 'customer_name' => 'text', 'total' => 'number', 'paid' => 'number', 'created_at' => 'date']);

        return view('public.business.admin.retail.reports.dues', $v);
    }
}
