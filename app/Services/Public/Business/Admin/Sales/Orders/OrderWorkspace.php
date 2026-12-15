<?php

namespace App\Services\Public\Business\Admin\Sales\Orders;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** One scoped orders workspace for retail, online, POS and restaurant; no extra orders table. */
final class OrderWorkspace
{
    public function query(Business $business, BusinessUser $actor, Request $request)
    {
        $query = app(SalesLocation::class)->scope(Order::query(), $business, $actor)
            ->whereNull('deleted_at');

        $filters = $request->validate([
            'source' => 'nullable|in:admin,online,pos,restaurant',
            'approval' => 'nullable|in:Approved,Pending,Rejected,Cancelled',
            'confirmation' => 'nullable|in:pending,confirmed',
            'payment' => 'nullable|in:unpaid,partial,paid',
            'service' => 'nullable|in:dine_in,takeaway,delivery,counter',
            'kitchen' => 'nullable|in:not_sent,queued,preparing,ready,served',
            'delivery' => 'nullable|in:pending,packed,shipped,delivered',
            'posting' => 'nullable|in:not_posted,posting,posted,failed,reversed',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        if (!empty($filters['source'])) $query->where('channel', $filters['source']);
        if (!empty($filters['approval'])) $query->where('approval_status', $filters['approval']);
        if (!empty($filters['posting'])) $query->where('posting_status', $filters['posting']);
        if (!empty($filters['delivery'])) $query->where('delivery_status', $filters['delivery']);
        if (!empty($filters['from'])) $query->whereDate('created_at', '>=', $filters['from']);
        if (!empty($filters['to'])) $query->whereDate('created_at', '<=', $filters['to']);

        if (($filters['confirmation'] ?? null) === 'pending') {
            $query->where('channel', 'online')->where(fn($q) => $q->where('status','!=','confirmed')
                ->orWhere('approval_status','!=','Approved')->orWhere(fn($x) => $x->whereNotNull('posting_status')->where('posting_status','!=','posted')));
        } elseif (($filters['confirmation'] ?? null) === 'confirmed') {
            $query->where('channel', 'online')->where('status','confirmed')->where('approval_status','Approved')
                ->where(fn($q) => $q->whereNull('posting_status')->orWhere('posting_status','posted'));
        }

        if (!empty($filters['payment'])) {
            // A credit note reduces the amount still payable, not revenue/stock posting.
            $expression = 'COALESCE(paid,0) + COALESCE(credited,0)';
            if ($filters['payment']==='paid') $query->whereRaw("{$expression} >= total AND total > 0");
            elseif ($filters['payment']==='partial') $query->whereRaw("paid > 0 AND {$expression} < total");
            else $query->whereRaw('paid <= 0 AND COALESCE(credited,0) < total');
        }
        if (!empty($filters['service'])) {
            $service=$filters['service'];
            if ($service==='delivery') $query->where(fn($q)=>$q->where('service_type','delivery')->orWhere(fn($x)=>$x->where('channel','online')->whereNull('service_type')));
            elseif ($service==='counter') $query->where(fn($q)=>$q->where('service_type','counter')->orWhere(fn($x)=>$x->where('channel','pos')->whereNull('service_type')));
            else $query->where('service_type',$service);
        }
        if (!empty($filters['kitchen'])) {
            $state=$filters['kitchen'];
            $query->where('channel','restaurant');
            if ($state==='not_sent') $query->whereDoesntHave('items', fn($q)=>$q->whereNotIn('kitchen_status',['draft','void'])->whereNotNull('kitchen_status'));
            else $query->whereHas('items',fn($q)=>$q->where('kitchen_status',$state));
        }
        return $query;
    }

    public function kitchen(array $ids, int $businessId): array
    {
        if (!$ids) return [];
        $rows=DB::table('order_items')->where('business_id',$businessId)->whereIn('order_id',$ids)
            ->where('kitchen_status','!=','void')->whereNull('deleted_at')
            ->select('order_id','kitchen_status')->selectRaw('COUNT(*) AS count_items')
            ->groupBy('order_id','kitchen_status')->get();
        $result=[];
        foreach ($rows as $r) $result[(int)$r->order_id][$r->kitchen_status ?: 'not_sent']=(int)$r->count_items;
        return $result;
    }

    public static function kitchenLabel(array $counts): string
    {
        $valid=array_filter($counts, fn($v)=>$v>0);
        if (!$valid || array_keys($valid)===['draft'] || array_keys($valid)===['not_sent']) return 'not_sent';
        $states=array_keys(array_filter($valid,fn($x)=>$x>0));
        if (count($states)===1) return $states[0]==='draft'?'not_sent':$states[0];
        if (isset($valid['preparing'])) return 'preparing';
        if (isset($valid['ready'])) return 'ready';
        if (isset($valid['queued'])) return 'queued';
        if (isset($valid['served']) && count($states)===1) return 'served';
        return 'mixed';
    }
}
