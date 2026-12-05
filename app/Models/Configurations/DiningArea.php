<?php
namespace App\Models\Configurations;
class DiningArea extends BaseConfiguration
{
    protected $table = 'config_dining_areas';
    protected static function booted(): void
    {
        static::creating(fn(self $row)=>\App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch::attachArea($row));
        static::updating(function(self $row){
            \App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch::immutable($row);
        });
    }
}
