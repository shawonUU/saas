<?php
namespace App\Services\Public\Business\Public\Ecommerce\Account\Notifications;
use App\Models\{Business,BusinessCustomer};
use Illuminate\Support\Facades\{DB,Schema};
final class CustomerOrderNotifications
{
    public const TABLE='customer_order_notifications';
    public const LABELS=[
        'received'=>['Order received','অর্ডার গ্রহণ করা হয়েছে'], 'confirmed'=>['Order confirmed','অর্ডার নিশ্চিত হয়েছে'], 'ready'=>['Order ready for delivery','অর্ডার ডেলিভারির জন্য প্রস্তুত'], 'packed'=>['Order packed','অর্ডার প্যাক করা হয়েছে'], 'shipped'=>['Order shipped','অর্ডার পাঠানো হয়েছে'], 'delivered'=>['Order delivered','অর্ডার ডেলিভারি হয়েছে'], 'failed'=>['Delivery attempt unsuccessful','ডেলিভারির চেষ্টা সফল হয়নি'], 'returned'=>['Parcel returned to the store','পার্সেল স্টোরে ফেরত এসেছে'], 'cancelled'=>['Order cancelled','অর্ডার বাতিল হয়েছে'], 'rejected'=>['Order rejected','অর্ডার প্রত্যাখ্যাত হয়েছে'],
        'credit.processed'=>['Return credit processed','রিটার্নের টাকা সমন্বয় হয়েছে'], 'refund.paid'=>['Refund payment processed','রিফান্ড পেমেন্ট সম্পন্ন হয়েছে'],
        'return.posted'=>['Return processed','রিটার্ন সম্পন্ন হয়েছে'], 'return.rejected'=>['Return request rejected','রিটার্ন আবেদন প্রত্যাখ্যাত হয়েছে'], 'cancel.approved'=>['Cancellation approved','বাতিল আবেদন অনুমোদিত হয়েছে'], 'cancel.rejected'=>['Cancellation request rejected','বাতিল আবেদন প্রত্যাখ্যাত হয়েছে']
    ];
    public static function ready(): bool{return Schema::hasTable(self::TABLE)&&Schema::hasTable('customer_notification_scan');}
    public function visible(Business $b,BusinessCustomer $c)
    {
        abort_unless((int)$c->business_id===(int)$b->id&&$b->is_active&&$b->approval_status==='Approved'&&$c->is_active&&$c->approval_status==='Approved',403);
        abort_unless(self::ready(),503,'Notification phase 8 migration required.');
        return DB::table(self::TABLE.' as n')->where('n.business_id',$b->id)->where('n.customer_id',$c->id)->whereExists(fn($o)=>$o->selectRaw('1')->from('orders as o')->whereColumn('o.id','n.order_id')->whereColumn('o.business_id','n.business_id')->whereColumn('o.customer_id','n.customer_id')->where('o.channel','online')->whereNull('o.deleted_at'));
    }
    // Deterministic, once-per-order milestone (once-per-request decision), not an event replay of every transition.
    public static function key(int $b,int $c,int $o,string $event,int $source): string{return hash('sha256',implode(':',[$b,$c,$o,$event,$source]));}
    private function eligible($q)
    {
        return $q->whereExists(fn($b)=>$b->selectRaw('1')->from('businesses as b')->whereColumn('b.id','o.business_id')->where('b.approval_status','Approved')->where('b.is_active',true)->whereNull('b.deleted_at'))
            ->whereExists(fn($c)=>$c->selectRaw('1')->from('business_customers as c')->whereColumn('c.id','o.customer_id')->whereColumn('c.business_id','o.business_id')->where('c.approval_status','Approved')->where('c.is_active',true)->whereNull('c.deleted_at'));
    }
    public function scan(int $limit=100): int
    {
        if(!self::ready())throw new \RuntimeException('Customer notification migration required');
        $cutoff=DB::table('customer_notification_scan')->where('id',1)->value('activated_at');if(!$cutoff)throw new \RuntimeException('Missing customer notification activation');
        $orders=DB::table('orders as o')->where('o.channel','online')->whereNotNull('o.customer_id')->whereNull('o.deleted_at');
        $sets=[
            'received'=>[(clone $orders)->where('o.created_at','>=',$cutoff)->whereNotIn('o.status',['cancelled','returned'])->whereNotIn('o.approval_status',['Rejected','Cancelled']),'o.id'],
            'confirmed'=>[(clone $orders)->where('o.posted_at','>=',$cutoff)->where('o.approval_status','Approved')->where('o.posting_status','posted')->where('o.status','confirmed'),'o.id'],
            'cancelled'=>[(clone $orders)->where('o.updated_at','>=',$cutoff)->where('o.status','cancelled'),'o.id'],
            'rejected'=>[(clone $orders)->where('o.updated_at','>=',$cutoff)->where('o.approval_status','Rejected')->where('o.status','!=','cancelled'),'o.id'],
        ];
        foreach(['ready','packed','shipped','delivered','failed','returned'] as $status)$sets[$status]=[(clone $orders)->where('o.updated_at','>=',$cutoff)->where('o.posting_status','posted')->where('o.approval_status','Approved')->whereIn('o.status',['confirmed','returned'])->where('o.delivery_status',$status),'o.id'];
        foreach(['return'=>['ecommerce_return_requests',['posted','rejected']],'cancel'=>['ecommerce_cancellation_requests',['approved','rejected']]] as $prefix=>[$table,$statuses])foreach($statuses as $status)$sets[$prefix.'.'.$status]=[(clone $orders)->join($table.' as r',fn($j)=>$j->on('r.order_id','=','o.id')->on('r.business_id','=','o.business_id')->on('r.customer_id','=','o.customer_id'))->whereNull('r.deleted_at')->where('r.reviewed_at','>=',$cutoff)->where('r.status',$status),'r.id'];
        $returns=(clone $orders)->join('returns as r',fn($j)=>$j->on('r.order_id','=','o.id')->on('r.business_id','=','o.business_id'))
            ->whereNull('r.deleted_at')->where('r.approval_status','Approved')->where('r.posting_status','posted');
        $sets['credit.processed']=[(clone $returns)->where('r.posted_at','>=',$cutoff)
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ecommerce_return_requests as cr')->whereColumn('cr.business_id','r.business_id')->whereColumn('cr.sale_return_id','r.id')->whereNull('cr.deleted_at')),'r.id'];
        $sets['refund.paid']=[(clone $returns)->join('payments as p',fn($j)=>$j->on('p.reference_id','=','r.id')->on('p.business_id','=','r.business_id'))
            ->where('p.reference_type','return')->where('p.direction','out')->whereNull('p.deleted_at')->where('p.created_at','>=',$cutoff),'p.id'];
        $count=0;
        foreach($sets as $event=>[$q,$source]){
            if(app()->isDownForMaintenance())break;
            $rows=$this->eligible($q)->select(['o.business_id','o.customer_id','o.id as order_id',$source.' as source_id']);
            // Use a separate source receipt column via order/source/event tuple, not a growing PHP seen-list.
            $rows->whereNotExists(fn($n)=>$n->selectRaw('1')->from(self::TABLE.' as n')->whereColumn('n.business_id','o.business_id')->whereColumn('n.customer_id','o.customer_id')->whereColumn('n.order_id','o.id')->where('n.event_type',$event)->whereColumn('n.source_id',$source));
            foreach($rows->orderBy($source)->limit(max(1,min(500,$limit)))->get() as $row){
                $count+=DB::table(self::TABLE)->insertOrIgnore(['business_id'=>$row->business_id,'customer_id'=>$row->customer_id,'order_id'=>$row->order_id,'source_id'=>$row->source_id,'event_type'=>$event,'event_key'=>self::key((int)$row->business_id,(int)$row->customer_id,(int)$row->order_id,$event,(int)$row->source_id),'created_at'=>now()]);
            }
        }
        return $count;
    }
}
