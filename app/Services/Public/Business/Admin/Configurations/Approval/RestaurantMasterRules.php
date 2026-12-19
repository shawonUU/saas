<?php
namespace App\Services\Public\Business\Admin\Configurations\Approval;

use App\Models\Business;
use App\Models\Configurations\{DiningTable,Product};
use App\Models\Public\Business\Admin\Sales\Orders\{Order,OrderItem};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Preserve restaurant dependencies when a master change is requested and when it is applied. */
final class RestaurantMasterRules
{
    public static function check(Business $business,string $slug,Model $row,string $operation,array $after=[]): void
    {
        if(!in_array($operation,['update','delete'],true))return;
        $disable=$operation==='delete'||!($after['is_active']??false);
        if($slug==='dining-areas'&&$disable){
            $tables=DiningTable::where('business_id',$business->id)->where('dining_area_id',$row->id);
            if($operation!=='delete')$tables->where('is_active',true);
            if($tables->exists())self::fail(t('Remove, deactivate or move the affected dining tables first.','আগে সংশ্লিষ্ট ডাইনিং টেবিল সরান, নিষ্ক্রিয় করুন অথবা স্থানান্তর করুন।'));
        }
        if($slug==='tables'&&($disable||(int)$row->capacity!==(int)($after['capacity']??$row->capacity)||(int)$row->dining_area_id!==(int)($after['dining_area_id']??$row->dining_area_id))){
            $open=Order::where('business_id',$business->id)->where('order_type','restaurant')->where('dining_table_id',$row->id)->whereIn('status',['draft','confirmed'])->whereNull('restaurant_closed_at')->exists();
            $reserved=DB::table('restaurant_reservations')->where('business_id',$business->id)->where('dining_table_id',$row->id)->whereNull('deleted_at')->whereIn('status',['confirmed','seated'])->where('ends_at','>',now())->exists();
            if($open||$reserved)self::fail(t('Close the open bill or move the reservation before changing this table.','এই টেবিল পরিবর্তনের আগে খোলা বিল বন্ধ করুন অথবা রিজার্ভেশন সরান।'));
        }
        if($slug==='kitchen-stations'&&$disable){
            $products=Product::where('business_id',$business->id)->where('kitchen_station_id',$row->id)->where('is_active',true)->exists();
            $tickets=OrderItem::where('business_id',$business->id)->where('kitchen_station_id',$row->id)->whereIn('kitchen_status',['queued','preparing','ready'])->exists();
            if($products||$tickets)self::fail(t('Move the active products and finish pending kitchen tickets before disabling this station.','এই স্টেশন বন্ধ করার আগে সক্রিয় পণ্য অন্য স্টেশনে দিন এবং অপেক্ষমাণ কিচেন টিকিট শেষ করুন।'));
        }
    }
    private static function fail(string $message): never {throw ValidationException::withMessages(['name'=>$message]);}
}
