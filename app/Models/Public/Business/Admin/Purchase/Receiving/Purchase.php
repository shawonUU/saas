<?php
namespace App\Models\Public\Business\Admin\Purchase\Receiving;
use Illuminate\Database\Eloquent\Model;
class Purchase extends Model { use \App\Models\Concerns\ErpCrud;  protected $table='purchases'; protected $guarded=[]; public function scopePosted($query){return $query->where('posting_status','posted')->where('approval_status','Approved');} public function items(){return $this->hasMany(PurchaseItem::class,'purchase_id');} }
