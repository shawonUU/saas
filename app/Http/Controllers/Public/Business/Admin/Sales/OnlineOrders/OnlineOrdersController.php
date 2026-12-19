<?php

namespace App\Http\Controllers\Public\Business\Admin\Sales\OnlineOrders;

use App\Http\Controllers\Public\Business\Admin\Sales\Orders\OrderController;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace;
use Illuminate\Http\Request;

class OnlineOrdersController extends OrderController
{
    public function index(Request $request, Access $access, OrderWorkspace $workspace)
    {
        return $this->listing($request, $access, $workspace, 'online-orders', true);
    }
}
