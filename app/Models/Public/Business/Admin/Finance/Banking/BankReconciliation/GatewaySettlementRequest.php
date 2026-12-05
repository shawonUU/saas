<?php
namespace App\Models\Public\Business\Admin\Finance\Banking\BankReconciliation;
use Illuminate\Database\Eloquent\Model;
class GatewaySettlementRequest extends Model {use \App\Models\Concerns\ErpCrud; protected $table='gateway_settlement_requests'; protected $guarded=[];}
