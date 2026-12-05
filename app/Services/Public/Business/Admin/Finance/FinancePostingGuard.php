<?php
namespace App\Services\Public\Business\Admin\Finance;
use App\Models\Business;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

class FinancePostingGuard
{
    public static function check(Business $business,string $source,int $sourceId): void
    {
        $table=match($source){'expense'=>'expenses','manual'=>'manual_journals','cash_transfer'=>'cash_transfers',default=>null};
        if ($table) {
            if (!Schema::hasColumn($table,'posting_status')||!DB::table($table)->where('business_id',$business->id)->where('id',$sourceId)->whereNull('deleted_at')->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first()) self::fail();
        }
        if ($source==='gateway_settlement') {
            if (!Schema::hasTable('gateway_settlement_requests') || DB::transactionLevel()<1 || !DB::table('gateway_settlement_requests')->where('business_id',$business->id)->where('gateway_payment_id',$sourceId)->whereNull('deleted_at')->where('approval_status','Approved')->where('posting_status','posting')->lockForUpdate()->first()) self::fail();
        }
        if ($source==='payment' && Schema::hasTable('finance_payment_requests')) {
            $payment=DB::table('payments')->where('business_id',$business->id)->where('id',$sourceId)->first();
            if (!$payment) self::fail();
            if (!$payment->request_key) return; // Existing sale/GRN/refund payments remain part of their original transaction.
            $instruction=DB::table('finance_payment_requests')->where('business_id',$business->id)->where('payment_key',$payment->request_key)->lockForUpdate()->first();
            if (!$instruction) return; // POS and other already-authorized sources use independent request keys.
            $supplier=$instruction->kind==='supplier';
            if ((int)$instruction->branch_id!==(int)$payment->branch_id||$instruction->deleted_at||$instruction->approval_status!=='Approved'||$instruction->posting_status!=='posting'||$instruction->posted_payment_id||$payment->reference_type!==($supplier?'purchase':'order')||$payment->direction!==($supplier?'out':'in')||(int)$payment->reference_id!==(int)$instruction->document_id||(float)$payment->amount!==(float)$instruction->amount||$payment->method!==$instruction->method||(string)$payment->reference_no!==(string)$instruction->reference_no) self::fail();
        }
    }
    private static function fail(): never { throw ValidationException::withMessages(['approval'=>'Finance document posting is not authorized.']); }
}
