<?php

namespace App\Services\Public\Business\Admin\Logistics\Cod\CodCollection;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Finance\PaymentRequests\FinancePaymentRequest;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Finance\Receivables\Collections\CustomerCollectionService;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** COD receipts are the existing approved customer-collection documents, never a second cash ledger. */
final class CodCollectionService
{
    public function submit(Business $business, BusinessUser $actor, array $data): Model
    {
        return DB::transaction(function () use ($business, $actor, $data) {
            app(ApprovalEngine::class)->lockBusiness($business);
            $order = app(DeliveryWorkflow::class)->query($business, $actor)
                ->where('delivery_status', 'delivered')->lockForUpdate()->findOrFail((int) ($data['document_id'] ?? 0));
            $pending = FinancePaymentRequest::where('business_id', $business->id)
                ->where('kind', 'customer')->where('document_id', $order->id)->whereNull('deleted_at')
                ->where('approval_status', 'Pending')->where('request_key', '!=', (string) ($data['request_key'] ?? ''))->exists();
            if ($pending) throw ValidationException::withMessages(['amount' => t(
                'A collection for this order is awaiting approval. Review it before adding another receipt.',
                'এই অর্ডারের আদায় অনুমোদনের অপেক্ষায় আছে। আরেকটি রসিদ যোগ করার আগে সেটি পর্যালোচনা করুন।')]);
            // This service independently enforces Finance collection permission, amount, source location and business date.
            return app(CustomerCollectionService::class)->submit($business, $actor, $data);
        }, 3);
    }
}
