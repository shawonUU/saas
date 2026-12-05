<?php
namespace App\Services\Public\Business\Admin\Finance\Payables\VendorPayments;
use App\Services\Public\Business\Admin\Finance\PaymentRequests\PaymentRequestService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
class VendorPaymentService extends PaymentRequestService
{
    protected function action(): string { return Actions::VENDOR_PAYMENT; }
    protected function kind(): string { return 'supplier'; }
}
