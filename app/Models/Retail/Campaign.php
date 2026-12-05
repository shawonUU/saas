<?php
namespace App\Models\Retail;
use Illuminate\Database\Eloquent\Model;
class Campaign extends Model
{
    use \App\Models\Concerns\ErpCrud;
    protected $table='campaigns';
    protected $guarded=[];
    protected function casts(): array {return ['is_active'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime'];}
}
