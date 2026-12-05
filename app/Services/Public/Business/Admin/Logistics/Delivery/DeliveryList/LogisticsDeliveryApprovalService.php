<?php
namespace App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryApprovalService;
class LogisticsDeliveryApprovalService extends DeliveryApprovalService
{
    protected function action(): string {return Actions::LOGISTICS_DELIVERY;}
}
