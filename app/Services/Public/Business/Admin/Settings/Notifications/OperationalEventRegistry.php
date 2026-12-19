<?php
namespace App\Services\Public\Business\Admin\Settings\Notifications;

use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Support\Facades\DB;

/** Code-owned scopes and message templates. Never accept a recipient, URL or scope from a request. */
final class OperationalEventRegistry
{
    // module/menu/child, list URL, English/Bangla title, high priority, owner-only, central allowed
    public const EVENTS=[
        'purchase.order.approved'=>['purchase','purchase-orders',null,'/purchase/purchase-orders','Purchase order approved','ক্রয় আদেশ অনুমোদিত',false,false,false],
        'purchase.receipt.posted'=>['purchase','receiving',null,'/purchase/receiving','Goods receipt posted','পণ্য গ্রহণ পোস্ট হয়েছে',false,false,false],
        'sales.order.posted'=>['sales','orders',null,'/sales/orders','Sales order posted','বিক্রয় অর্ডার পোস্ট হয়েছে',false,true,false],
        'sales.return.posted'=>['sales','returns',null,'/sales/returns','Sales return posted','বিক্রয় রিটার্ন পোস্ট হয়েছে',false,true,false],
        'sales.cancel.posted'=>['sales','orders',null,'/sales/orders','Sales cancellation posted','বিক্রয় বাতিল পোস্ট হয়েছে',false,true,false],
        'sales.refund.posted'=>['sales','returns',null,'/sales/returns','Sales refund posted','বিক্রয় ফেরত অর্থ পোস্ট হয়েছে',false,true,false],
        'restaurant.bill.posted'=>['sales','restaurant-pos',null,'/sales/restaurant-pos','Restaurant bill posted','রেস্টুরেন্ট বিল পোস্ট হয়েছে',false,true,false],
        'ecommerce.order.received'=>['ecommerce','online-orders','online-order-list','/ecommerce/online-orders/online-order-list','New online order','নতুন অনলাইন অর্ডার',true,false,false],
        'inventory.transfer.posted'=>['inventory','movements','stock-transfer','/inventory/movements/stock-transfer','Stock transfer posted','স্টক ট্রান্সফার পোস্ট হয়েছে',false,false,false],
        'inventory.adjustment.posted'=>['inventory','movements','stock-adjustment','/inventory/movements/stock-adjustment','Stock adjustment posted','স্টক সমন্বয় পোস্ট হয়েছে',false,true,false],
        'inventory.wastage.posted'=>['inventory','movements','wastage','/inventory/movements/wastage','Wastage posted','অপচয় পোস্ট হয়েছে',false,true,false],
        'inventory.low-stock'=>['inventory','stock','low-stock','/inventory/stock/low-stock','Warehouse low stock','গুদামে স্টক কম',true,false,false],
        'restaurant.production.posted'=>['restaurant','production',null,'/restaurant/production','Kitchen production posted','কিচেন উৎপাদন পোস্ট হয়েছে',false,true,false],
        'restaurant.kitchen.queued'=>['restaurant','kitchen-display','kitchen-tickets','/restaurant/kitchen-display/kitchen-tickets','Kitchen item queued','কিচেনে নতুন আইটেম',false,false,false],
        'restaurant.kitchen.ready'=>['sales','restaurant-pos',null,'/sales/restaurant-pos','Kitchen item ready','খাবার প্রস্তুত',false,false,false],
        'sales.kitchen.ready'=>['sales','orders',null,'/sales/orders','Order ready from kitchen','কিচেন থেকে অর্ডার প্রস্তুত',false,false,false],
        'restaurant.reservation.created'=>['restaurant','dining','reservations','/restaurant/dining/reservations','New reservation','নতুন রিজার্ভেশন',false,false,false],
        'finance.customer.payment'=>['finance','receivables','collections','/finance/receivables/collections','Customer collection posted','কাস্টমার আদায় পোস্ট হয়েছে',false,true,false],
        'finance.vendor.payment'=>['finance','payables','vendor-payments','/finance/payables/vendor-payments','Vendor payment posted','ভেন্ডর পেমেন্ট পোস্ট হয়েছে',false,true,false],
        'finance.expense.posted'=>['finance','expenses','expense-list','/finance/expenses/expense-list','Expense posted','খরচ পোস্ট হয়েছে',false,true,false],
        'finance.voucher.posted'=>['finance','ledger','journal-entries','/finance/ledger/journal-entries','Journal voucher posted','জার্নাল ভাউচার পোস্ট হয়েছে',false,true,true],
        'finance.transfer.posted'=>['finance','banking','bank-transfers','/finance/banking/bank-transfers','Cash/bank transfer posted','নগদ/ব্যাংক ট্রান্সফার পোস্ট হয়েছে',false,true,true],
        'finance.gateway.settled'=>['finance','banking','bank-reconciliation','/finance/banking/bank-reconciliation','Gateway settlement posted','গেটওয়ে সেটেলমেন্ট পোস্ট হয়েছে',false,true,false],
        'logistics.delivery.changed'=>['logistics','delivery','delivery-list','/logistics/delivery/delivery-list','Delivery status changed','ডেলিভারি স্ট্যাটাস পরিবর্তিত',false,false,false],
        'logistics.delivery.ready'=>['logistics','delivery','delivery-list','/logistics/delivery/delivery-list','New order ready for delivery','নতুন অর্ডার ডেলিভারির জন্য প্রস্তুত',false,false,false],
        'hr.attendance.absent'=>['hr','attendance','daily-attendance','/hr/attendance/daily-attendance','Approved absence recorded','অনুমোদিত অনুপস্থিতি রেকর্ড হয়েছে',false,false,false],
        'settings.branch-day.reminder'=>['settings','business','business-date','/settings/business/business-date/branch','Branch day closing reminder','শাখার দিন বন্ধের স্মরণিকা',true,false,false],
        'settings.branch-day.overdue'=>['settings','business','business-date','/settings/business/business-date/branch','Branch day closing overdue','শাখার দিন বন্ধের সময় শেষ',true,false,false],
        'settings.business-day.reminder'=>['settings','business','business-date','/settings/business/business-date','Business day closing reminder','বিজনেস দিন বন্ধের স্মরণিকা',true,false,true],
        'settings.business-day.overdue'=>['settings','business','business-date','/settings/business/business-date','Business day closing overdue','বিজনেস দিন বন্ধের সময় শেষ',true,false,true],
    ];
    public function authorizedTypes(Business $b,BusinessUser $u): array
    {
        $nav=app(BusinessNavigation::class)->forBusiness($b,$u);$owner=$u->isOwnerOf($b);$types=[];
        foreach(self::EVENTS as $key=>$d){
            if($d[7]&&!$owner)continue;
            $menu=$nav->firstWhere('slug',$d[0])?->menus->firstWhere('slug',$d[1]);
            if(!$menu)continue;
            if($d[2]===null?$menu->children->isEmpty():$menu->children->contains('slug',$d[2]))$types[]=$key;
        }
        return $types;
    }
    public function visibleEvents(Business $b,BusinessUser $u)
    {
        $q=DB::table('business_notification_operations')->where('business_id',$b->id)->whereIn('event_type',$this->authorizedTypes($b,$u));
        $access=app(BranchAccess::class);if(!$access->ready())return $q->whereRaw('1=0');
        $ids=$access->allowed($b,$u)->pluck('id')->all();if(!$ids)return $q->whereRaw('1=0');
        $central=$access->global($b,$u);$centralTypes=array_keys(array_filter(self::EVENTS,fn($d)=>$d[8]));
        return $q->where(function($q)use($ids,$central,$centralTypes){
            $q->whereIn('branch_id',$ids);
            if($central)$q->orWhere(fn($x)=>$x->whereNull('branch_id')->whereNull('other_branch_id')->whereIn('event_type',$centralTypes));
        })->where(fn($q)=>$q->whereNull('other_branch_id')->orWhereIn('other_branch_id',$ids));
    }
    public function payload(object $e): array
    {
        $d=self::EVENTS[$e->event_type]??throw new \LogicException('Unknown operational event.');
        $branches=DB::table('branches')->where('business_id',$e->business_id)->whereIn('id',array_filter([$e->branch_id,$e->other_branch_id]))->pluck('name','id');
        $location=$e->branch_id?($branches[$e->branch_id]??''): 'Central';
        if($e->other_branch_id&&$e->other_branch_id!==$e->branch_id)$location.=' → '.($branches[$e->other_branch_id]??'');
        $prefix=trim((string)$e->document_label);$prefix=$prefix!==''?$prefix.' · ':'';
        return ['title'=>$d[4],'title_bn'=>$d[5],'message'=>$prefix.$location.' · '.$d[4].'.','message_bn'=>$prefix.$location.' · '.$d[5].'।','module'=>$d[0],'event'=>$e->event_type,'url'=>$d[3]];
    }
}
