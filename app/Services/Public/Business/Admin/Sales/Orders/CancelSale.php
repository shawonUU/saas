<?php

namespace App\Services\Public\Business\Admin\Sales\Orders;

use App\Models\Accounts\Account;
use App\Models\Accounts\GatewayPayment;
use App\Models\Accounts\Journal;
use App\Models\Accounts\JournalLine;
use App\Models\Business;
use App\Models\Configurations\Variant;
use App\Models\Inventory\StockMovement;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelSale
{
    public function cancel(Business $b, Order $order,?int $approvalId=null): void
    {
        DB::transaction(function () use ($b, $order,$approvalId) {
            Business::whereKey($b->id)->lockForUpdate()->firstOrFail();
            $order = Order::where('business_id', $b->id)->lockForUpdate()->findOrFail($order->id);
            $this->validate($b,$order);
            if($approvalId===null) {
                if($order->branch_id!==null)throw ValidationException::withMessages(['approval'=>'Use the branch-aware cancellation document service.']);
                \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireNoWorkflow($b,'orders');
                \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::requireOnlineReview($b,$order,\App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::ONLINE_CANCEL);
            }
            else \App\Services\Public\Business\Admin\Sales\SalesPostingGuard::approvedAction($b,$approvalId,'cancel',(int)$order->id);
            // Reverse the posted movement snapshot, including recipe ingredients and its original warehouse.
            // Current product settings may have changed since the order was posted.
            $movements = StockMovement::where('business_id', $b->id)->where('source_type', 'order')->where('source_id', $order->id)->where('quantity', '<', 0)->orderBy('id')->get();
            foreach ($movements as $movement) {
                $variant = Variant::where('business_id', $b->id)->findOrFail($movement->variant_id);
                app(Inventory::class)->move($b, $variant, -(float) $movement->quantity, 'sale_cancel', (float) $movement->unit_cost, 'order_cancel', $order->id, 'Cancel unpaid order', $movement->warehouse_id);
            }
            $journal = Journal::where('business_id', $b->id)->where('source_type', 'order')->where('source_id', $order->id)->firstOrFail();
            $entries = [];
            foreach (JournalLine::where('business_id', $b->id)->where('journal_id', $journal->id)->get() as $line) {
                $code = Account::where('business_id', $b->id)->findOrFail($line->account_id)->code;
                $entries[$code] = [(float) $line->credit, (float) $line->debit];
            }
            app(Accounting::class)->post($b, 'order_cancel', $order->id, 'Cancel '.$order->order_no, $entries);
            $order->update(['status' => 'cancelled']);
        });
    }
    public function validate(Business $b,Order $order): void
    {
        if($order->deleted_at || (int)$order->business_id!==(int)$b->id || ($order->posting_status!==null && $order->posting_status!=='posted'))throw ValidationException::withMessages(['order'=>'Only posted orders can be cancelled.']);
        if ($order->order_type === 'restaurant') {
            throw ValidationException::withMessages(['order' => t('Cancel open bills from Restaurant POS. Use a sales return for a posted restaurant bill.', 'খোলা বিল Restaurant POS থেকে বাতিল করুন। পোস্ট করা রেস্টুরেন্ট বিলের জন্য সেলস রিটার্ন ব্যবহার করুন।')]);
        }
        if ($order->status !== 'confirmed' || $order->approval_status !== 'Approved' || $order->paid > 0 || $order->credited > 0
            || !in_array($order->delivery_status, ['pending', 'ready', 'packed'], true) || $order->dispatched_at) {
            throw ValidationException::withMessages(['order' => t('Only unpaid orders that have not been dispatched or returned can be cancelled.', 'ডিসপ্যাচ বা রিটার্ন হয়নি এমন অপরিশোধিত অর্ডারই বাতিল করা যাবে।')]);
        }
        if ($order->items()->where('business_id', $b->id)->whereNull('deleted_at')
            ->whereIn('kitchen_status', ['queued', 'preparing', 'ready', 'served'])->exists()) {
            throw ValidationException::withMessages(['order' => t('Kitchen preparation has started. Use the authorized return process for this order.', 'কিচেনের কাজ শুরু হয়েছে। এই অর্ডারের জন্য অনুমোদিত রিটার্ন প্রক্রিয়া ব্যবহার করুন।')]);
        }
        if (\App\Models\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment\DeliveryChangeRequest::where('business_id', $b->id)
            ->where('order_id', $order->id)->where('approval_status', 'Pending')->whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['order' => t('Resolve the pending delivery update before cancellation.', 'বাতিলের আগে অপেক্ষমাণ ডেলিভারি আপডেট নিষ্পত্তি করুন।')]);
        }
        if (GatewayPayment::where('business_id', $b->id)->where('order_id', $order->id)->whereIn('status', ['paid', 'initiated'])->exists()) {
            throw ValidationException::withMessages(['order' => 'Gateway payment already recorded.']);
        }
        if(\App\Models\Retail\CourierShipment::where('business_id',$b->id)->where('order_id',$order->id)
            ->whereNotIn('status',['cancelled','failed'])->whereNull('deleted_at')->exists())throw ValidationException::withMessages(['order'=>t('Resolve or cancel the courier booking before cancelling this order.','অর্ডার বাতিলের আগে কুরিয়ার বুকিং নিষ্পত্তি বা বাতিল করুন।')]);
    }
}
