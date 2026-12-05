<?php

namespace App\Http\Controllers\Public\Business\Admin\Configurations\Tables;

use App\Http\Controllers\Public\Business\Admin\Configurations\RestaurantMasterController;
use App\Models\Business;
use App\Models\Configurations\DiningArea;
use App\Models\Configurations\DiningTable;

class DiningTableController extends RestaurantMasterController
{
    protected const SLUG = 'tables';

    protected const TITLE = 'Tables';

    protected const TITLE_BN = 'টেবিল';

    protected const MODEL = DiningTable::class;

    protected const FIELDS = [
        'name' => ['label' => 'Name', 'label_bn' => 'নাম', 'type' => 'text', 'required' => true, 'options' => []],
        'name_bn' => ['label' => 'Bangla Name', 'label_bn' => 'বাংলা নাম', 'type' => 'text', 'required' => false, 'options' => []],
        'description' => ['label' => 'Description', 'label_bn' => 'বিবরণ', 'type' => 'textarea', 'required' => false, 'options' => []],
        'dining_area_id' => ['label' => 'Dining Area', 'label_bn' => 'ডাইনিং এরিয়া', 'type' => 'select', 'required' => true, 'options' => []],
        'capacity' => ['label' => 'Seats', 'label_bn' => 'আসন', 'type' => 'integer', 'required' => true, 'options' => []],
    ];

    protected function fields(Business $tenant): array
    {
        $fields = static::FIELDS;
        $areas = app(\App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch::class)->scope(DiningArea::query(),$tenant)->where('is_active',true)->where('approval_status','Approved')->orderBy('name')->get();
        $fields['dining_area_id']['options'] = $areas->pluck('name', 'id')->all();
        $fields['dining_area_id']['options_bn'] = $areas->mapWithKeys(fn ($a) => [$a->id => $a->name_bn ?: $a->name])->all();

        return $fields;
    }

}
