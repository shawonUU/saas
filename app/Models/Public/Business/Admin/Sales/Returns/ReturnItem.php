<?php
namespace App\Models\Public\Business\Admin\Sales\Returns;
use Illuminate\Database\Eloquent\Model;
class ReturnItem extends Model { use \App\Models\Concerns\ErpCrud;  protected $table='return_items'; protected $guarded=[]; protected function casts():array{return ['restock'=>'boolean','quantity'=>'decimal:3','amount'=>'decimal:2'];} }
