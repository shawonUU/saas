<?php

namespace App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList;

use App\Models\Business;
use App\Models\BusinessUser;
use Illuminate\Http\Request;

final class DeliveryWorkspace
{
    /** One branch-scoped source powers lists, counts, reports and exports. Date filters use order creation date. */
    public function query(Business $business, BusinessUser $actor, Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100', 'channel' => 'nullable|in:online,admin',
            'state' => 'nullable|in:all,active,ready,packed,shipped,delivered,failed,returned',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d'.($request->filled('from') ? '|after_or_equal:from' : ''),
        ]);
        $query = app(DeliveryWorkflow::class)->query($business, $actor);
        if (!empty($filters['channel'])) $query->where('channel', $filters['channel']);
        if (!empty($filters['from'])) $query->whereDate('created_at', '>=', $filters['from']);
        if (!empty($filters['to'])) $query->whereDate('created_at', '<=', $filters['to']);
        if (!empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(fn ($q) => $q->where('order_no', 'like', '%'.$term.'%')
                ->orWhere('customer_name', 'like', '%'.$term.'%')->orWhere('customer_phone', 'like', '%'.$term.'%')
                ->orWhere('tracking_number', 'like', '%'.$term.'%')->orWhere('courier_name', 'like', '%'.$term.'%')
                ->orWhere('rider_name', 'like', '%'.$term.'%'));
        }
        return $query;
    }

    public function state($query, string $state)
    {
        if ($state === 'active') return $query->whereIn('delivery_status', ['ready', 'packed', 'shipped', 'failed']);
        if (in_array($state, DeliveryWorkflow::QUEUE_STATES, true)) return $query->where('delivery_status', $state);
        return $query;
    }

    public function summary($query): array
    {
        $rows = (clone $query)->select('delivery_status')->selectRaw('COUNT(*) AS orders_count')
            ->selectRaw('SUM(total) AS order_total, SUM(paid) AS received_total, SUM(credited) AS credited_total')
            ->selectRaw('SUM(CASE WHEN total > COALESCE(paid,0) + COALESCE(credited,0) THEN total - COALESCE(paid,0) - COALESCE(credited,0) ELSE 0 END) AS outstanding')
            ->groupBy('delivery_status')->get()->keyBy('delivery_status');
        return ['states' => $rows, 'count' => (int) $rows->sum('orders_count'),
            'order_total' => (float) $rows->sum('order_total'), 'received_total' => (float) $rows->sum('received_total'),
            'credited_total' => (float) $rows->sum('credited_total'), 'outstanding' => (float) $rows->sum('outstanding')];
    }
}
