<?php
namespace App\Models\Configurations;
class DiningTable extends BaseConfiguration
{
    protected $table = 'config_dining_tables';
    protected static function booted(): void
    {
        static::creating(fn(self $row)=>\App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch::attachParent($row,'config_dining_areas','dining_area_id'));
        static::updating(function(self $row){
            \App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch::immutable($row);
            \App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch::attachParent($row,'config_dining_areas','dining_area_id');
        });
    }
    public function diningArea(){ return $this->belongsTo(DiningArea::class,'dining_area_id'); }
}
