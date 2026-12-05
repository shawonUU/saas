<?php
namespace App\Services\Public\Business\Admin\Finance\Receivables\Collections;
use App\Services\Public\Business\Admin\Finance\PaymentRequests\PaymentRequestService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
class CustomerCollectionService extends PaymentRequestService
{
    protected function action(): string { return Actions::CUSTOMER_COLLECTION; }
    protected function kind(): string { return 'customer'; }
}
