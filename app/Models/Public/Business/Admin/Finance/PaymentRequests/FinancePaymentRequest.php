<?php
namespace App\Models\Public\Business\Admin\Finance\PaymentRequests;
use Illuminate\Database\Eloquent\Model;
class FinancePaymentRequest extends Model { use \App\Models\Concerns\ErpCrud; protected $table='finance_payment_requests'; protected $guarded=[]; protected static function booted(): void {static::updating(function(self $row){if($row->isDirty(['business_id','branch_id','warehouse_id']))throw \Illuminate\Validation\ValidationException::withMessages(['branch_id'=>'Document location cannot be changed.']);});} }
