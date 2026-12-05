<?php
namespace App\Models\Public\Business\Admin\Ecommerce\OnlineOrders\Fulfillment;
use Illuminate\Database\Eloquent\Model;
class DeliveryChangeRequest extends Model {use \App\Models\Concerns\ErpCrud; protected $table='delivery_change_requests'; protected $guarded=[];}
