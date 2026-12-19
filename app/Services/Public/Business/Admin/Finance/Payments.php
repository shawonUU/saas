<?php

namespace App\Services\Public\Business\Admin\Finance;

use App\Models\Accounts\Payment;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry as Actions;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use Illuminate\Support\Facades\Auth;
use App\Models\Configurations\PaymentMethod;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Models\Public\Business\Admin\Purchase\PurchaseReturns\PurchaseReturn;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Returns\SaleReturn;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Payments
{
    private ?array $restaurantPaymentGrant=null;
    /** Ordinary later POS payments retain all configured methods; if a collection policy
     * exists use the approval-controlled Customer Collections feature instead. */
    public function payRestaurantOrder(Business $business,Order $order,float $amount,string $method,string $ref='',?string $requestKey=null,?int $configurationMethodId=null): void
    {
        abort_unless((int)$order->business_id===(int)$business->id && $order->order_type==='restaurant',403);
        if($order->branch_id===null){$this->payOrder($business,$order,$amount,$method,$ref,$requestKey,$configurationMethodId);return;}
        $actor=Auth::guard('business_admin')->user();
        abort_unless($actor instanceof BusinessUser&&$requestKey,403);
        DB::transaction(function()use($business,$order,$amount,$method,$ref,$requestKey,$configurationMethodId,$actor){
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            app(ApprovalEngine::class)->authorize($business,$actor,Actions::RESTAURANT_BILL,'create');
            $order=Order::where('business_id',$business->id)->where('order_type','restaurant')->lockForUpdate()->findOrFail($order->id);
            app(SalesLocation::class)->target($business,$actor,'orders',(int)$order->id);
            app(SalesLocation::class)->identity($business,$order);
            abort_unless($order->approval_status==='Approved'&&$order->posting_status==='posted',422,'Only a posted restaurant bill can receive payment.');
            $policy=app(Actions::class)->configuredWorkflow($business,Actions::CUSTOMER_COLLECTION);
            if($policy&&!Payment::where('business_id',$business->id)->where('request_key',$requestKey)->exists())throw ValidationException::withMessages(['approval'=>t('Customer collection approval is configured. Submit the payment through Customer Collections.','আদায়ের অনুমোদন চালু রয়েছে। কাস্টমার কালেকশন থেকে পেমেন্ট জমা দিন।')]);
            if(!Payment::where('business_id',$business->id)->where('request_key',$requestKey)->exists()){
                $days=app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BusinessDateService::class);
                $state=$days->current($business);$state=$state->newQuery()->whereKey($state->id)->lockForUpdate()->firstOrFail();
                if($days->status($state)['overdue'])throw ValidationException::withMessages(['business_date'=>t('Close the overdue business day before posting.','পোস্ট করার আগে মেয়াদোত্তীর্ণ ব্যবসায়িক দিন বন্ধ করুন।')]);
            }
            $this->restaurantPaymentGrant=[(int)$business->id,(int)$order->id,$requestKey];
            try{$this->payOrder($business,$order,$amount,$method,$ref,$requestKey,$configurationMethodId);}
            finally{$this->restaurantPaymentGrant=null;}
        });
    }
    private function validateAmount(float $amount, string $method): void
    {
        if (! in_array($method, ['cash', 'bank'], true) || ! is_finite($amount) || round($amount, 2) <= 0) {
            throw ValidationException::withMessages(['amount' => t('Select a method and enter a positive amount.', 'পদ্ধতি নির্বাচন করে শূন্যের বেশি টাকা লিখুন।')]);
        }
    }

    private function record(Business $business, string $type, int $id, string $method, string $direction, float $amount, string $ref, ?string $key = null, ?int $configurationMethodId = null): Payment
    {
        $branch=in_array($type,['purchase','order','return'],true)?app(\App\Services\Public\Business\Admin\Configurations\Branch\LedgerLocation::class)->branch($business,$type,$id):null;
        $operationalDate=app(\App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BranchDayService::class)->postingDate($business,$branch);
        return Payment::create([
            'business_id' => $business->id, 'branch_id' => $branch, 'branch_business_date' => $operationalDate, 'reference_type' => $type, 'reference_id' => $id,
            'method' => $method, 'direction' => $direction, 'amount' => $amount, 'reference_no' => $ref ?: null,
            'request_key' => $key ?: null, 'configuration_method_id' => $configurationMethodId,
        ]);
    }

    /** Configuration changes select an existing ledger account; they never create another payment ledger. */
    public function method(Business $business, string $fallback, ?int $configurationMethodId = null): array
    {
        $method = $fallback;
        if ($configurationMethodId) {
            $configuration = PaymentMethod::where('business_id', $business->id)->where('is_active', true)
                ->where('approval_status', 'Approved')->find($configurationMethodId);
            if (! $configuration) {
                throw ValidationException::withMessages(['payment_method_id' => t('The payment method is unavailable.', 'পেমেন্ট পদ্ধতিটি পাওয়া যাচ্ছে না।')]);
            }
            $method = $configuration->method_type;
        } elseif (! in_array($method, ['cash', 'bank'], true)) {
            throw ValidationException::withMessages(['payment_method' => t('Select an available payment method.', 'একটি চালু পেমেন্ট পদ্ধতি নির্বাচন করুন।')]);
        }
        $account = match ($method) {
            'cash' => '1000', 'bank', 'other' => '1100', 'mobile' => '1110', 'card' => '1150',
            default => null,
        };
        if (! $account) {
            throw ValidationException::withMessages(['payment_method' => t('Unsupported payment method.', 'পেমেন্ট পদ্ধতিটি সমর্থিত নয়।')]);
        }

        return ['method' => $method, 'account' => $account, 'configuration_method_id' => $configurationMethodId];
    }

    public function payOrder(Business $business, Order $order, float $amount, string $method, string $ref = '', ?string $requestKey = null, ?int $configurationMethodId = null): void
    {
        DB::transaction(function () use ($business, $order, $amount, $method, $ref, $requestKey, $configurationMethodId): void {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $order = Order::where('business_id', $business->id)->lockForUpdate()->findOrFail($order->id);
            $amount = round($amount, 2);
            if (! is_finite($amount) || $amount <= 0) {
                throw ValidationException::withMessages(['amount' => t('Enter a positive payment amount.', 'শূন্যের বেশি পেমেন্টের টাকা লিখুন।')]);
            }
            if ($requestKey) {
                $existing = Payment::where('business_id', $business->id)->where('request_key', $requestKey)->first();
                if ($existing) {
                    if ($existing->reference_type !== 'order' || (int) $existing->reference_id !== (int) $order->id
                        || $existing->direction !== 'in' || abs((float) $existing->amount - $amount) > .001
                        || (! $configurationMethodId && $existing->method !== $method) || (int) $existing->configuration_method_id !== (int) $configurationMethodId
                        || (string) $existing->reference_no !== $ref) {
                        throw ValidationException::withMessages(['request_key' => t('This payment reference was already used for another payment.', 'এই পেমেন্ট রেফারেন্সটি অন্য পেমেন্টে ব্যবহার করা হয়েছে।')]);
                    }

                    return;
                }
            }
            $resolved = $this->method($business, $method, $configurationMethodId);
            if (! in_array($order->status, ['confirmed', 'returned'], true) || (($order->posting_status!==null||$order->branch_id!==null) && ($order->approval_status!=='Approved' || !in_array($order->posting_status,['posting','posted'],true)))) {
                throw ValidationException::withMessages(['order' => t('Only a posted sale can receive payment.', 'শুধু পোস্ট করা বিক্রয়ের পেমেন্ট গ্রহণ করা যাবে।')]);
            }
            if($order->branch_id!==null&&$order->posting_status==='posted'){
                $instruction=$requestKey?DB::table('finance_payment_requests')->where('business_id',$business->id)->where('payment_key',$requestKey)->where('kind','customer')->where('document_id',$order->id)->where('branch_id',$order->branch_id)->where('warehouse_id',$order->warehouse_id)->where('approval_status','Approved')->where('posting_status','posting')->whereNull('deleted_at')->lockForUpdate()->first():null;
                if(!$instruction&&($order->order_type!=='restaurant'||$this->restaurantPaymentGrant!==[(int)$business->id,(int)$order->id,$requestKey]))throw ValidationException::withMessages(['approval'=>'Use the branch-aware customer collection document service.']);
            }
            if ($amount > round((float) $order->total - (float) $order->paid - (float) $order->credited, 2) + .00001) {
                throw ValidationException::withMessages(['amount' => t('Amount exceeds order due.', 'পেমেন্ট অর্ডারের বকেয়ার চেয়ে বেশি।')]);
            }
            $payment = $this->record($business, 'order', $order->id, $resolved['method'], 'in', $amount, $ref, $requestKey, $configurationMethodId);
            $order->increment('paid', $amount);
            app(Accounting::class)->post($business, 'payment', $payment->id, 'Customer payment '.$order->order_no, [$resolved['account'] => [$amount, 0], '1200' => [0, $amount]]);
        });
    }

    public function gatewayOrder(Business $business, Order $order, float $amount, string $providerReference): void
    {
        abort_unless(DB::transactionLevel()>0,422,'Gateway posting requires a transaction.');
        Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
        $order = Order::where('business_id', $business->id)->where('channel','online')->whereNull('deleted_at')->lockForUpdate()->findOrFail($order->id);
        app(SalesLocation::class)->identity($business,$order);
        $amount = round($amount, 2);
        if ($order->status !== 'confirmed' || ($order->posting_status!==null && ($order->approval_status!=='Approved' || $order->posting_status!=='posted')) || $amount <= 0 || $amount > round((float) $order->total - (float) $order->paid - (float) $order->credited, 2) + .00001) {
            throw ValidationException::withMessages(['payment' => t('Gateway amount exceeds order due or the sale is not confirmed.', 'গেটওয়ের টাকা অর্ডারের বকেয়ার চেয়ে বেশি অথবা বিক্রয় নিশ্চিত করা হয়নি।')]);
        }
        $payment = $this->record($business, 'order', $order->id, 'bank', 'in', $amount, 'SSL:'.$providerReference);
        $order->increment('paid', $amount);
        app(Accounting::class)->post($business, 'payment', $payment->id, 'Gateway validated (awaiting settlement) '.$order->order_no, ['1150' => [$amount, 0], '1200' => [0, $amount]]);
    }

    public function payPurchase(Business $business, Purchase $purchase, float $amount, string $method, string $ref = '', ?string $requestKey = null): void
    {
        DB::transaction(function () use ($business,$purchase,$amount,$method,$ref,$requestKey): void {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $this->validateAmount($amount, $method);
            $purchase = Purchase::where('business_id', $business->id)->lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->posting_status !== 'posted' || $purchase->approval_status !== 'Approved') throw ValidationException::withMessages(['purchase'=>'Only approved and posted receipts can receive payment.']);
            $amount = round($amount, 2);
            if ($amount > round((float) $purchase->total - (float) $purchase->paid - (float) PurchaseReturn::where('business_id', $business->id)->where('purchase_id', $purchase->id)->sum('ap_credit'), 2) + .00001) {
                throw ValidationException::withMessages(['amount' => 'Amount exceeds supplier due.']);
            }
            $payment = $this->record($business, 'purchase', $purchase->id, $method, 'out', $amount, $ref, $requestKey);
            $purchase->increment('paid', $amount);
            app(Accounting::class)->post($business, 'payment', $payment->id, 'Supplier payment '.$purchase->purchase_no, ['2000' => [$amount, 0], ($method === 'bank' ? '1100' : '1000') => [0, $amount]]);
        });
    }

    public function validateRefund(Business $business, SaleReturn $return, float $amount,string $method): SaleReturn
    {
        $this->validateAmount($amount, $method);
        $return = SaleReturn::where('business_id', $business->id)->whereNull('deleted_at')->posted()->lockForUpdate()->findOrFail($return->id);
        $amount = round($amount, 2);
        $order = Order::where('business_id', $business->id)->lockForUpdate()->findOrFail($return->order_id);
        if(!in_array($order->status,['confirmed','returned'],true)) throw ValidationException::withMessages(['order'=>'Order is not posted.']);
        $totalRefunded = SaleReturn::where('business_id', $business->id)->whereNull('deleted_at')->posted()->where('order_id', $order->id)->sum('refunded');
        $refundable = max(0, round((float) $order->paid - (float) $totalRefunded - max(0, (float) $order->total - (float) $order->credited), 2));
        if ($amount > round((float) $return->amount - (float) $return->refunded, 2) + .00001 || $amount > $refundable + .00001) {
            throw ValidationException::withMessages(['amount' => 'Refund exceeds return credit or the paid amount after remaining customer dues.']);
        }
        return $return;
    }
    public function refund(Business $business,SaleReturn $return,float $amount,string $method,string $ref='',?int $approvalId=null): void
    {
        DB::transaction(function()use($business,$return,$amount,$method,$ref,$approvalId){
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $return=$this->validateRefund($business,$return,$amount,$method);$amount=round($amount,2);
            if($approvalId===null){
                if($return->branch_id!==null)throw ValidationException::withMessages(['approval'=>'Use the branch-aware refund document service.']);
                \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireNoWorkflow($business,'returns');
            }
            else {
                $approved=\App\Services\Public\Business\Admin\Sales\SalesPostingGuard::approvedAction($business,$approvalId,'refund',(int)$return->id);
                if(round((float)$approved->amount,2)!==$amount || $approved->method!==$method || (string)$approved->reference_no!==$ref)throw ValidationException::withMessages(['approval'=>'Refund instruction does not match the approved amount/method.']);
            }
            $payment = $this->record($business, 'return', $return->id, $method, 'out', $amount, $ref);
            $return->increment('refunded', $amount);
            app(Accounting::class)->post($business, 'payment', $payment->id, 'Customer refund', ['1200' => [$amount, 0], ($method === 'bank' ? '1100' : '1000') => [0, $amount]]);
        });
    }
}
