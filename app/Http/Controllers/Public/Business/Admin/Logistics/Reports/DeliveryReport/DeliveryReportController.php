<?php

namespace App\Http\Controllers\Public\Business\Admin\Logistics\Reports\DeliveryReport;

use App\Http\Controllers\Controller;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkspace;
use App\Services\Public\Business\Admin\Shared\Lists;
use Illuminate\Http\Request;

class DeliveryReportController extends Controller
{
    public function index(Request $request, Access $access, DeliveryWorkspace $workspace)
    {
        $context = $access->check($request, 'logistics', 'reports', 'delivery-report');
        $context['state'] = $request->query('state', 'all');
        $query = $workspace->state($workspace->query($context['business'], $context['user'], $request), $context['state']);
        $context['summary'] = $workspace->summary($query);
        $context['labels'] = DeliveryWorkflow::labels();
        $context['records'] = Lists::page($query, $request, [
            'id' => 'number', 'order_no' => 'text', 'channel' => 'text', 'customer_name' => 'text',
            'customer_phone' => 'text', 'courier_name' => 'text', 'rider_name' => 'text',
            'tracking_number' => 'text', 'delivery_status' => 'text', 'total' => 'number', 'paid' => 'number',
            'credited' => 'number', 'delivery_attempts' => 'number', 'created_at' => 'date', 'dispatched_at' => 'date', 'delivered_at' => 'date',
        ]);
        $context['canViewDelivery'] = $context['modules']->firstWhere('slug', 'logistics')?->menus
            ->firstWhere('slug', 'delivery')?->children->contains('slug', 'delivery-list') ?? false;
        return view('public.business.admin.logistics.reports.delivery-report.index', $context);
    }
}
