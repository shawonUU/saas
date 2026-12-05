<?php
namespace App\Models\Public\Business\Admin\Purchase\Receiving;
use Illuminate\Database\Eloquent\Model;
use App\Models\Configurations\Variant;
class PurchaseItem extends Model { use \App\Models\Concerns\ErpCrud;  protected $table='purchase_items'; protected $guarded=[]; public function variant(){return $this->belongsTo(Variant::class,'variant_id');} }
