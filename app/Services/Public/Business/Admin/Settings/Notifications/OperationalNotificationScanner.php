<?php
namespace App\Services\Public\Business\Admin\Settings\Notifications;

use App\Models\{Business,BusinessUser};
use App\Models\Public\Business\Admin\Settings\Business\BusinessDate\{BusinessDaySetting,BranchDaySetting};
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BusinessDateService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;

/** Read committed ERP facts. This scanner never writes business documents or calls providers. */
final class OperationalNotificationScanner
{
    public function ready(): bool
    {return Schema::hasTable('business_notification_operations')&&Schema::hasTable('business_notification_scan_state')&&Schema::hasColumn('notifications','operation_event_id');}
    private function source(string $table,string $time,$cutoff): Builder
    {return DB::table($table.' as s')->whereNull('s.deleted_at')->where('s.'.$time,'>=',$cutoff)->where('s.'.$time,'<=',now());}
    private function posted(string $table,$cutoff): Builder
    {return $this->source($table,'posted_at',$cutoff)->where('s.approval_status','Approved')->where('s.posting_status','posted');}
    private function warehouse(Builder $q,string $column='warehouse_id',string $alias='w',bool $matchBranch=false): Builder
    {
        return $q->join('warehouses as '.$alias,function($j)use($column,$alias,$matchBranch){$j->on($alias.'.id','=','s.'.$column)->on($alias.'.business_id','=','s.business_id');if($matchBranch)$j->on($alias.'.branch_id','=','s.branch_id');})->whereNull($alias.'.deleted_at');
    }
    private function rows(Builder $q,string $time,string $branch='s.branch_id',string $label='s.code',?string $other=null): Builder
    {
        $q->select(['s.id as source_id','s.business_id',$branch.' as branch_id','s.'.$time.' as source_at',$label.' as document_label']);
        return $other?$q->addSelect($other.' as other_branch_id'):$q->selectRaw('NULL as other_branch_id');
    }
    /** Definitions are tied to actual source columns, not audit action names or route replay. */
    public function queries($cutoff): array
    {
        $q=[];
        $q['purchase.order.approved']=$this->rows($this->warehouse($this->source('purchase_orders','approved_at',$cutoff)->where('s.approval_status','Approved'),'warehouse_id','w',true),'approved_at','s.branch_id','s.po_no');
        $q['purchase.receipt.posted']=$this->rows($this->warehouse($this->posted('purchases',$cutoff),'warehouse_id','w',true),'posted_at','s.branch_id','s.purchase_no');
        $q['sales.order.posted']=$this->rows($this->warehouse($this->posted('orders',$cutoff)->where('s.channel','admin')->whereIn('s.order_type',['standard','retail_pos'])->where('s.status','!=','cancelled'),'warehouse_id','w',true),'posted_at','s.branch_id','s.order_no');
        $q['restaurant.bill.posted']=$this->rows($this->warehouse($this->posted('orders',$cutoff)->where('s.order_type','restaurant')->where('s.status','!=','cancelled'),'warehouse_id','w',true),'posted_at','s.branch_id','s.order_no');
        $q['sales.return.posted']=$this->rows($this->warehouse($this->posted('returns',$cutoff),'warehouse_id','w',true),'posted_at');
        // Receipt is distinct from successful posting. Pending COD orders may be announced as received.
        $q['ecommerce.order.received']=$this->rows($this->warehouse($this->source('orders','created_at',$cutoff)->where('s.channel','online')->whereNotIn('s.status',['cancelled','returned'])->whereNotIn('s.approval_status',['Rejected','Cancelled']),'warehouse_id','w',true),'created_at','s.branch_id','s.order_no');
        $q['logistics.delivery.ready']=$this->rows($this->warehouse($this->source('orders','delivery_ready_at',$cutoff)->where('s.delivery_status','ready')->where('s.status','confirmed')->where('s.approval_status','Approved')->where(fn($x)=>$x->whereNull('s.posting_status')->orWhere('s.posting_status','posted')),'warehouse_id','w',true),'delivery_ready_at','s.branch_id','s.order_no');
        $transfer=$this->warehouse($this->warehouse($this->posted('stock_transfers',$cutoff),'from_warehouse_id','w'),'to_warehouse_id','dest');
        $q['inventory.transfer.posted']=$this->rows($transfer,'posted_at','w.branch_id','s.transfer_no','dest.branch_id');
        foreach(['inventory.adjustment.posted'=>'stock_adjustments','inventory.wastage.posted'=>'restaurant_wastages','restaurant.production.posted'=>'restaurant_productions'] as $key=>$table)$q[$key]=$this->rows($this->warehouse($this->posted($table,$cutoff)),'posted_at','w.branch_id');
        // Use real payment records and their committed source journals. No Pending instruction can qualify.
        foreach(['finance.customer.payment'=>['order','in'],'finance.vendor.payment'=>['purchase','out']] as $key=>[$type,$direction]){
            $parent=$type==='order'?'orders':'purchases';
            $payment=$this->source('payments','created_at',$cutoff)->where('s.reference_type',$type)->where('s.direction',$direction)->join($parent.' as d',fn($j)=>$j->on('d.id','=','s.reference_id')->on('d.business_id','=','s.business_id')->on('d.branch_id','=','s.branch_id'))->join('warehouses as w',fn($j)=>$j->on('w.id','=','d.warehouse_id')->on('w.business_id','=','d.business_id')->on('w.branch_id','=','d.branch_id'))->whereNull('d.deleted_at')->whereNull('w.deleted_at')->whereExists(fn($j)=>$j->selectRaw('1')->from('journals as j')->whereColumn('j.business_id','s.business_id')->whereColumn('j.source_id','s.id')->where('j.source_type','payment')->whereNull('j.deleted_at'));
            $q[$key]=$this->rows($payment,'created_at');
        }
        foreach(['finance.expense.posted'=>'expenses','finance.voucher.posted'=>'manual_journals','finance.transfer.posted'=>'cash_transfers','finance.gateway.settled'=>'gateway_settlement_requests','logistics.delivery.changed'=>'delivery_change_requests'] as $key=>$table){
            $query=$this->posted($table,$cutoff);
            if(in_array($table,['gateway_settlement_requests','delivery_change_requests'],true))$this->warehouse($query,'warehouse_id','w',true);
            $q[$key]=$this->rows($query,'posted_at');
        }
        foreach(['sales.cancel.posted'=>'cancel','sales.refund.posted'=>'refund'] as $key=>$kind)$q[$key]=$this->rows($this->warehouse($this->posted('sales_action_requests',$cutoff)->where('s.kind',$kind),'warehouse_id','w',true),'posted_at','s.branch_id','s.document_no');
        // KOT status lives on order items, not a separate ticket table. Notify current queue/ready items only.
        foreach(['restaurant.kitchen.queued'=>['sent_at',['queued','preparing']],'restaurant.kitchen.ready'=>['ready_at',['ready']],'sales.kitchen.ready'=>['ready_at',['ready']]] as $key=>[$time,$status]){
            $items=$this->source('order_items',$time,$cutoff)->whereIn('s.kitchen_status',$status)->join('orders as o',fn($j)=>$j->on('o.id','=','s.order_id')->on('o.business_id','=','s.business_id'))->join('warehouses as w',fn($j)=>$j->on('w.id','=','o.warehouse_id')->on('w.business_id','=','o.business_id')->on('w.branch_id','=','o.branch_id'))->whereIn('o.status',['draft','confirmed'])->where('o.approval_status','Approved')->whereNull('o.deleted_at')->whereNull('w.deleted_at');
            if($key==='restaurant.kitchen.ready')$items->where('o.order_type','restaurant');
            if($key==='sales.kitchen.ready')$items->where('o.order_type','!=','restaurant');
            $q[$key]=$this->rows($items,$time,'o.branch_id','o.order_no');
        }
        $q['restaurant.reservation.created']=$this->rows($this->source('restaurant_reservations','created_at',$cutoff)->whereIn('s.status',['confirmed','seated']),'created_at');
        $q['hr.attendance.absent']=DB::table('hr_attendances as s')->where('s.approval_status','Approved')->where('s.attendance_status','Absent')->where('s.approved_at','>=',$cutoff)->where('s.approved_at','<=',now())->select(['s.id as source_id','s.business_id','s.branch_id','s.approved_at as source_at'])->selectRaw('NULL as other_branch_id, NULL as document_label');
        $stock=$this->warehouse($this->source('warehouse_stocks','updated_at',$cutoff))->where('s.updated_at','>=',now()->subDay())->where('s.quantity','<=',5)->join('variants as v',fn($j)=>$j->on('v.id','=','s.variant_id')->on('v.business_id','=','s.business_id'))->join('products as p',fn($j)=>$j->on('p.id','=','v.product_id')->on('p.business_id','=','s.business_id'))->where('p.track_stock',true)->where('v.is_active',true)->where('v.approval_status','Approved')->where('p.is_active',true)->where('p.approval_status','Approved')->whereNull('v.deleted_at')->whereNull('p.deleted_at');
        $q['inventory.low-stock']=$this->rows($stock,'updated_at','w.branch_id','v.sku');
        return $q;
    }
    private function enqueue(string $type,object $row,string $occurrence='once'): bool
    {
        $d=OperationalEventRegistry::EVENTS[$type];$b=Business::where('is_active',true)->where('approval_status','Approved')->find($row->business_id);if(!$b)return false;
        $branch=$row->branch_id===null?null:(int)$row->branch_id;$other=$row->other_branch_id===null?null:(int)$row->other_branch_id;
        if($branch===null&&(!$d[8]||$other!==null))return false;
        foreach(array_unique(array_filter([$branch,$other],fn($x)=>$x!==null)) as $id)if(!DB::table('branches')->where('business_id',$b->id)->where('id',$id)->where('is_active',true)->where('approval_status','Approved')->whereNull('deleted_at')->exists())return false;
        return DB::table('business_notification_operations')->insertOrIgnore(['business_id'=>$b->id,'event_type'=>$type,'source_id'=>$row->source_id,'occurrence'=>$occurrence,'branch_id'=>$branch,'other_branch_id'=>$other,'document_label'=>Str::limit((string)($row->document_label??''),95,''),'source_at'=>$row->source_at,'created_at'=>now(),'updated_at'=>now()])===1;
    }
    public function scan(int $limit=50): int
    {
        if(!$this->ready())return 0;$cutoff=DB::table('business_notification_scan_state')->where('id',1)->value('activated_at');if(!$cutoff)throw new \RuntimeException('Operational notification activation state missing.');$count=0;$failures=[];
        foreach($this->queries($cutoff) as $type=>$query){
            try {
            $occurrence=$type==='inventory.low-stock'?now()->toDateString():'once';
            // No id watermark: old Pending documents that post later are discovered too. Receipt uniqueness handles overlapping workers.
            // Only known, active business/branch records can consume the bounded batch; central events are explicitly declared.
            $query->whereExists(fn($b)=>$b->selectRaw('1')->from('businesses as b')->whereColumn('b.id','s.business_id')->where('b.is_active',true)->where('b.approval_status','Approved')->whereNull('b.deleted_at'));
            $outer=DB::query()->fromSub($query,'fact')->whereNotExists(fn($r)=>$r->selectRaw('1')->from('business_notification_operations as r')->whereColumn('r.business_id','fact.business_id')->whereColumn('r.source_id','fact.source_id')->where('r.event_type',$type)->where('r.occurrence',$occurrence));
            $outer->where(function($x)use($type){$x->whereExists(fn($b)=>$b->selectRaw('1')->from('branches as b')->whereColumn('b.id','fact.branch_id')->whereColumn('b.business_id','fact.business_id')->where('b.is_active',true)->where('b.approval_status','Approved')->whereNull('b.deleted_at'));if(OperationalEventRegistry::EVENTS[$type][8])$x->orWhereNull('fact.branch_id');});
            $outer->where(fn($x)=>$x->whereNull('fact.other_branch_id')->orWhereExists(fn($b)=>$b->selectRaw('1')->from('branches as b')->whereColumn('b.id','fact.other_branch_id')->whereColumn('b.business_id','fact.business_id')->where('b.is_active',true)->where('b.approval_status','Approved')->whereNull('b.deleted_at')));
            foreach($outer->orderBy('fact.source_id')->limit($limit)->get() as $row)$count+=(int)$this->enqueue($type,$row,$occurrence);
            }catch(\Throwable $e){$failures[]=$type;logger()->warning('Operational notification source failed.',['event_type'=>$type]);}
        }
        $count+=$this->scanDays();
        if($failures)throw new \RuntimeException('Operational event source check failed: '.implode(', ',$failures));
        return $count;
    }
    private function scanDays(): int
    {
        $count=0;$service=app(BusinessDateService::class);
        foreach([BusinessDaySetting::class,BranchDaySetting::class] as $model){
            $isBranch=$model===BranchDaySetting::class;
            $model::where('manual_mode',true)->orderBy('id')->chunkById(100,function($settings)use(&$count,$service,$isBranch){
                foreach($settings as $s){
                    $status=$service->status($s);if(!$status['alert']&&!$status['overdue'])continue;
                    $type='settings.'.($isBranch?'branch-day':'business-day').'.'.($status['overdue']?'overdue':'reminder');
                    $row=(object)['business_id'=>$s->business_id,'source_id'=>$s->id,'branch_id'=>$isBranch?$s->branch_id:null,'other_branch_id'=>null,'document_label'=>$status['business_date'],'source_at'=>now()];
                    // One reminder and one overdue event per open date; never mutate a business day.
                    $count+=(int)$this->enqueue($type,$row,$status['business_date']);
                }
            });
        }
        return $count;
    }
    public function publishPending(NotificationService $notices,int $limit=100): int
    {
        if(!$this->ready()||!$notices->ready())return 0;
        $ids=DB::table('business_notification_operations')->whereNull('processed_at')->where(fn($q)=>$q->whereNull('retry_at')->orWhere('retry_at','<=',now()))->orderBy('id')->limit($limit)->pluck('id');
        foreach($ids as $id){try{$notices->publishOperation((int)$id);}catch(\Throwable $e){DB::table('business_notification_operations')->where('id',$id)->whereNull('processed_at')->update(['retry_at'=>now()->addMinutes(5),'updated_at'=>now()]);logger()->warning('Operational notification import failed.',['event_id'=>(int)$id]);}}
        return $ids->count();
    }
}
