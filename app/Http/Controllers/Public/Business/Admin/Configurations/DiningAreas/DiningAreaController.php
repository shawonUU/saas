<?php
namespace App\Http\Controllers\Public\Business\Admin\Configurations\DiningAreas;
use App\Http\Controllers\Public\Business\Admin\Configurations\RestaurantMasterController;
use App\Models\Configurations\DiningArea;

class DiningAreaController extends RestaurantMasterController
{
    protected const SLUG = 'dining-areas';
    protected const TITLE = 'Dining Areas';
    protected const TITLE_BN = 'ডাইনিং এরিয়া';
    protected const MODEL = DiningArea::class;
    protected const FIELDS = [
        'name' => ['label'=>'Name','label_bn'=>'নাম','type'=>'text','required'=>true,'options'=>[]],
        'name_bn' => ['label'=>'Bangla Name','label_bn'=>'বাংলা নাম','type'=>'text','required'=>false,'options'=>[]],
        'description' => ['label'=>'Description','label_bn'=>'বিবরণ','type'=>'textarea','required'=>false,'options'=>[]],
    ];
}
