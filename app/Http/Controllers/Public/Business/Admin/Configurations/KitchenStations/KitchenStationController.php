<?php

namespace App\Http\Controllers\Public\Business\Admin\Configurations\KitchenStations;

use App\Http\Controllers\Public\Business\Admin\Configurations\RestaurantMasterController;
use App\Models\Configurations\KitchenStation;

class KitchenStationController extends RestaurantMasterController
{
    protected const SLUG = 'kitchen-stations';

    protected const TITLE = 'Kitchen Stations';

    protected const TITLE_BN = 'কিচেন স্টেশন';

    protected const MODEL = KitchenStation::class;

    protected const FIELDS = [
        'name' => ['label' => 'Name', 'label_bn' => 'নাম', 'type' => 'text', 'required' => true, 'options' => []],
        'name_bn' => ['label' => 'Bangla Name', 'label_bn' => 'বাংলা নাম', 'type' => 'text', 'required' => false, 'options' => []],
        'description' => ['label' => 'Description', 'label_bn' => 'বিবরণ', 'type' => 'textarea', 'required' => false, 'options' => []],
    ];

}
