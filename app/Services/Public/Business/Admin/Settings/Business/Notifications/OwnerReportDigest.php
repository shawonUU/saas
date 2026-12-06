<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use App\Models\{Business,BusinessUser};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Support\Facades\DB;
final class OwnerReportDigest
{
    public const EVENTS=[
        'sales_report'=>'automation.owner-sales', 'stock_report'=>'automation.owner-stock', 'finance_report'=>'automation.owner-finance'
    ];
    // Catalog scope must match the corresponding real admin page. Only owners receive these snapshots.
    public const DEFINITIONS=[
        'automation.owner-sales'=>['sales','reports','sales-summary','Posted sales snapshot','পোস্ট করা বিক্রয়ের সারাংশ','/sales/reports/sales-summary','owner-report-sales'],
        'automation.owner-stock'=>['inventory','stock','low-stock','Low stock snapshot','কম স্টকের সারাংশ','/inventory/stock/low-stock','owner-report-stock'],
        'automation.owner-finance'=>['finance','expenses','expense-list','Posted expense snapshot','পোস্ট করা খরচের সারাংশ','/finance/expenses/expense-list','owner-report-finance'],
    ];
    public static function permittedEvents(Business $b,BusinessUser $u): array
    {
        if(!$b->is_active||$b->approval_status!=='Approved'||!$u->is_active||$u->approval_status!=='Approved'||!$u->isOwnerOf($b)||(int)$u->role?->business_id!==(int)$b->id||!$u->role?->is_active||$u->role?->approval_status!=='Approved')return [];
        $branch=app(BranchAccess::class);if(!$branch->ready()||!$branch->global($b,$u)||$branch->allowed($b,$u)->isEmpty())return [];
        $nav=app(BusinessNavigation::class)->forBusiness($b,$u);$events=[];
        foreach(self::DEFINITIONS as $event=>$d){$menu=$nav->firstWhere('slug',$d[0])?->menus->firstWhere('slug',$d[1]);if($menu&&$menu->children->contains('slug',$d[2]))$events[]=$event;}
        return $events;
    }
    public static function permitted(Business $b,BusinessUser $u,string $event): bool
    {return in_array($event,self::permittedEvents($b,$u),true);}
    public static function payload(Business $b,BusinessUser $u,string $event,array $period,object $s): ?array
    {
        if(!self::permitted($b,$u,$event))return null;$d=self::DEFINITIONS[$event];$ids=app(BranchAccess::class)->allowed($b,$u)->pluck('id')->all();$date=$period['start']->setTimezone($s->timezone)->toDateString();
        if($event==='automation.owner-stock'){
            $q=DB::table('warehouse_stocks as s')->join('warehouses as w',fn($j)=>$j->on('w.id','=','s.warehouse_id')->on('w.business_id','=','s.business_id'))->join('variants as v',fn($j)=>$j->on('v.id','=','s.variant_id')->on('v.business_id','=','s.business_id'))->join('products as p',fn($j)=>$j->on('p.id','=','v.product_id')->on('p.business_id','=','s.business_id'))->where('s.business_id',$b->id)->whereIn('w.branch_id',$ids)->where('p.track_stock',true)->where('s.quantity','<=',5);
            foreach(['s','w','v','p'] as $alias)$q->whereNull($alias.'.deleted_at');foreach(['w','v','p'] as $alias)$q->where($alias.'.is_active',true)->where($alias.'.approval_status','Approved');
            $count=$q->count();$message="Current snapshot: $count tracked warehouse/variant records at or below 5 units.";$bn="বর্তমান অবস্থা: $count টি গুদাম/ভ্যারিয়েন্ট রেকর্ডে স্টক ৫ ইউনিট বা কম।";
        }else{
            $sales=$event==='automation.owner-sales';$q=DB::table($sales?'orders':'expenses')->where('business_id',$b->id)->whereIn('branch_id',$ids)->whereNull('deleted_at')->where('approval_status','Approved')->where('posting_status','posted')->where('posted_at','>=',$period['start'])->where('posted_at','<',$period['end']);
            if($sales)$q->whereIn('status',['confirmed','returned']);$count=(clone $q)->count();$amount=number_format((float)$q->sum($sales?'total':'amount'),2,'.',',');
            $message=$sales?"$date: $count posted orders; document total $amount (not net revenue).":"$date: $count posted expenses; document total $amount.";
            $bn=$sales?"$date: $count টি পোস্ট করা অর্ডার; মোট $amount (নিট বিক্রয় নয়)।":"$date: $count টি পোস্ট করা খরচ; মোট $amount।";
        }
        return ['title'=>$d[3],'title_bn'=>$d[4],'message'=>$message,'message_bn'=>$bn,'module'=>$d[0],'event'=>$event,'url'=>$d[5],'automation_day'=>$period['day']];
    }
}
