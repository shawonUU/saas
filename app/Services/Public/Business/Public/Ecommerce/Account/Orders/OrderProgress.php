<?php

namespace App\Services\Public\Business\Public\Ecommerce\Account\Orders;

use App\Models\Public\Business\Admin\Sales\Orders\Order;

/** Customer-facing progress comes from approved order facts, never courier text alone. */
final class OrderProgress
{
    public static function confirmed(Order $order): bool
    {
        return $order->approval_status==='Approved' && in_array($order->posting_status,[null,'posted'],true)
            && in_array($order->status,['confirmed','returned'],true);
    }

    public static function state(Order $order): string
    {
        if($order->status==='cancelled'||$order->approval_status==='Cancelled')return 'cancelled';
        if($order->approval_status==='Rejected')return 'rejected';
        if($order->status==='returned')return 'return_processed';
        if(!self::confirmed($order))return 'received';
        return $order->delivery_status==='pending'?'processing':(string)$order->delivery_status;
    }

    public static function timeline(Order $order): array
    {
        $steps=[
            'received'=>['Order received','অর্ডার গৃহীত'], 'confirmed'=>['Confirmed','নিশ্চিত'],
            'ready'=>['Ready for delivery','ডেলিভারির জন্য প্রস্তুত'], 'packed'=>['Packed','প্যাক করা হয়েছে'],
            'shipped'=>['On the way','পথে আছে'], 'delivered'=>['Delivered','পৌঁছেছে'],
        ];
        $position=0;
        if(self::confirmed($order))$position=match($order->delivery_status){
            'ready'=>2,'packed'=>3,'shipped','failed','returned'=>4,'delivered'=>5,default=>1,
        };
        if(in_array(self::state($order),['cancelled','rejected'],true))$position=0;
        $timeline=[];
        foreach($steps as $key=>$label)$timeline[]=['key'=>$key,'label'=>t(...$label),'done'=>count($timeline)<=$position];
        return $timeline;
    }
}
