<?php

namespace App\Services\Public\Business\Admin\Inventory\PoReceive;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** One GRN ledger, with the Inventory → PO Receive permission and approval policy. */
final class PoReceiveService extends Purchases
{
    protected function action(): string { return Actions::PO_RECEIVE; }

    public function create(Business $business, array $data, BusinessUser $actor, ?int $poId = null): Purchase
    {
        if (!$poId) {
            throw ValidationException::withMessages([
                'purchase_order_id' => t('Select an approved purchase order to receive.', 'গ্রহণের জন্য অনুমোদিত ক্রয় আদেশ নির্বাচন করুন।'),
            ]);
        }
        Validator::make($data, ['pay_amount' => 'prohibited', 'payment_method' => 'prohibited'], [
            'pay_amount.prohibited' => t('Record supplier payments from Vendor Payments after the receipt is posted.', 'রসিদ পোস্ট হওয়ার পরে Vendor Payments থেকে সরবরাহকারীর পেমেন্ট দিন।'),
            'payment_method.prohibited' => t('Record supplier payments from Vendor Payments after the receipt is posted.', 'রসিদ পোস্ট হওয়ার পরে Vendor Payments থেকে সরবরাহকারীর পেমেন্ট দিন।'),
        ])->validate();

        return parent::create($business, $data, $actor, $poId);
    }
}
