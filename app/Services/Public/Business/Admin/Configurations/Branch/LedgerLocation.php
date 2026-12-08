<?php
namespace App\Services\Public\Business\Admin\Configurations\Branch;

use App\Models\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Accounting dimensions come from persisted source records, never a mutable browser session. */
final class LedgerLocation
{
    public function branch(Business $business,string $source,int $id): ?int
    {
        $tenant=(int)$business->id;
        if($source==='gateway_settlement'){
            $gp=DB::table('gateway_payments')->where('business_id',$tenant)->where('id',$id)->first();
            $instruction=DB::table('gateway_settlement_requests')->where('business_id',$tenant)->where('gateway_payment_id',$id)->whereNull('deleted_at')->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first();
            $order=$gp?DB::table('orders')->where('business_id',$tenant)->where('id',$gp->order_id)->whereNull('deleted_at')->first():null;
            if(!$instruction||!$order)throw ValidationException::withMessages(['journal'=>'Gateway settlement source missing.']);
            app(SalesLocation::class)->same($business,$instruction,$order);
            return $order->branch_id===null?null:$this->checked($business,(int)$order->branch_id);
        }
        if($source==='payment'){
            $payment=DB::table('payments')->where('business_id',$tenant)->where('id',$id)->first();
            if(!$payment)throw ValidationException::withMessages(['journal'=>'Payment source not found.']);
            return $payment->branch_id===null?null:$this->checked($business,(int)$payment->branch_id);
        }
        if(in_array($source,['order','order_cancel','return'],true)){
            $table=$source==='return'?'returns':'orders';
            $doc=DB::table($table)->where('business_id',$tenant)->where('id',$id)->first();
            if(!$doc)throw ValidationException::withMessages(['journal'=>'Sales posting source not found.']);
            return $doc->branch_id===null?null:$this->checked($business,(int)$doc->branch_id);
        }
        if(in_array($source,['manual','cash_transfer'],true)){
            $table=$source==='manual'?'manual_journals':'cash_transfers';
            $doc=DB::table($table)->where('business_id',$tenant)->where('id',$id)->whereNull('deleted_at')->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first();
            if(!$doc)throw ValidationException::withMessages(['journal'=>'Financial posting source is missing or not authorized.']);
            return $doc->branch_id===null?null:$this->checked($business,(int)$doc->branch_id);
        }
        if($source==='purchase_return'){
            $id=(int)DB::table('purchase_returns')->where('business_id',$tenant)->where('id',$id)->value('purchase_id');$source='purchase';
        }
        if(in_array($source,['purchase','expense'],true)){
            $table=$source==='purchase'?'purchases':'expenses';
            $doc=DB::table($table)->where('business_id',$tenant)->where('id',$id)->first();
            if(!$doc||!$doc->branch_id)throw ValidationException::withMessages(['journal'=>'Posting source has no branch.']);
            return $this->checked($business,(int)$doc->branch_id);
        }
        if ($source === 'stock_in') {
            $receipt = DB::table('stock_in_receipts')->where('business_id', $tenant)->where('id', $id)
                ->whereIn('type', ['opening_balance', 'owner_contribution'])->where('total', '>', 0)
                ->where('approval_status', 'Approved')->where('posting_status', 'posting')->whereNull('deleted_at')->lockForUpdate()->first();
            if (!$receipt) throw ValidationException::withMessages(['journal' => t('Stock receipt is unavailable.', 'স্টক ইন রিসিট ব্যবহারযোগ্য নয়।')]);
            app(DocumentLocation::class)->verify($business, (int) $receipt->branch_id, (int) $receipt->warehouse_id);
            return (int) $receipt->branch_id;
        }
        if(in_array($source,['stock_adjustment','restaurant_wastage'],true)){
            $table=$source==='stock_adjustment'?'stock_adjustments':'restaurant_wastages';
            $warehouse=DB::table($table)->where('business_id',$tenant)->where('id',$id)->value('warehouse_id');
            $branch=DB::table('warehouses')->where('business_id',$tenant)->where('id',$warehouse)->value('branch_id');
            if(!$branch)throw ValidationException::withMessages(['journal'=>'Inventory posting source has no branch.']);
            return $this->checked($business,(int)$branch);
        }
        // Untouched operations remain business-wide. NULL deliberately means unallocated,
        // not the selected workspace and not a guess about historical physical location.
        return null;
    }
    private function checked(Business $business,int $id): int
    {
        if(!DB::table('branches')->where('business_id',$business->id)->where('id',$id)->exists())throw ValidationException::withMessages(['journal'=>'Foreign or missing branch on posting source.']);
        return $id;
    }
}
