<?php

namespace App\Services\Public\Business\Admin\Restaurant\KitchenDisplay\KitchenTickets;

use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Configurations\DiningTable;
use App\Models\Configurations\KitchenStation;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Public\Business\Admin\Sales\Orders\OrderItem;
use App\Services\Public\Business\Admin\Configurations\Branch\RestaurantBranch;
use App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation;
use App\Services\Public\Business\Admin\Sales\Orders\OrderKitchenService;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantPosService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** One kitchen queue for Sales, storefront and Restaurant POS tickets. */
class KitchenTicketService
{
    private function scope(Business $business, ?BusinessUser $actor = null)
    {
        $actor ??= Auth::guard('business_admin')->user();
        if ($actor instanceof BusinessUser) {
            return app(SalesLocation::class)->scope(Order::query(), $business, $actor)->whereNull('deleted_at');
        }
        // Preserve trusted legacy service calls; never broaden them to all branch orders.
        return app(RestaurantBranch::class)->workspaceOrders(Order::query(), $business)->whereNull('deleted_at');
    }

    public function find(Business $business, int $id, ?BusinessUser $actor = null, bool $lock = false): Order
    {
        $query = $this->scope($business, $actor);
        if ($lock) $query->lockForUpdate();
        return $query->findOrFail($id);
    }

    public function orders(Business $business, ?int $stationId = null, ?BusinessUser $actor = null): array
    {
        if ($stationId) {
            KitchenStation::where('business_id', $business->id)->where('is_active', true)
                ->where('approval_status', 'Approved')->findOrFail($stationId);
        }
        $orders = $this->scope($business, $actor)->whereIn('status', ['draft', 'confirmed'])
            ->where('delivery_status', 'pending')
            ->where(fn ($query) => $query
                ->where(fn ($restaurant) => $restaurant->where('order_type', 'restaurant')
                    ->whereNull('approval_input')->whereNull('posting_status')
                    ->where(fn ($check) => $check->where('status', 'draft')
                        ->orWhere(fn ($legacy) => $legacy->where('status', 'confirmed')->whereNull('branch_id')->whereNotNull('posted_at'))))
                ->orWhere(fn ($posted) => $posted->where('status', 'confirmed')->where('approval_status', 'Approved')
                    ->where(fn ($posting) => $posting->where('posting_status', 'posted')
                        ->orWhere(fn ($legacy) => $legacy->whereNull('posting_status')->whereNull('approval_input')))))
            ->whereHas('items', fn ($query) => $query->where('business_id', $business->id)->whereNull('deleted_at')
                ->whereColumn('returned_quantity', '<', 'quantity')
                ->whereIn('kitchen_status', ['queued', 'preparing', 'ready'])
                ->when($stationId, fn ($q) => $q->where('kitchen_station_id', $stationId)))
            ->oldest('id')->limit(200)->get();

        return array_map(function (array $data) use ($stationId): array {
            $data['items'] = array_values(array_filter($data['items'], fn (array $item): bool =>
                in_array($item['kitchen_status'], ['queued', 'preparing', 'ready'], true) && $item['preparation_quantity'] > 0
                && (!$stationId || (int) $item['kitchen_station_id'] === $stationId)));
            return $data;
        }, $this->snapshots($business, $orders));
    }

    public function update(Business $business, int $orderId, int $itemId, int $version, string $status, ?BusinessUser $actor = null): Order
    {
        return DB::transaction(function () use ($business, $orderId, $itemId, $version, $status, $actor): Order {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            app(RestaurantBranch::class)->assertKitchenPolicy($business);
            $order = $this->find($business, $orderId, $actor, true);
            app(RestaurantPosService::class)->checkVersion($order, $version);
            app(OrderKitchenService::class)->assertCanPrepare($business, $order);
            $item = $order->items()->where('business_id', $business->id)->whereNull('deleted_at')
                ->lockForUpdate()->findOrFail($itemId);
            $next = ['queued' => 'preparing', 'preparing' => 'ready', 'ready' => 'served'];
            if (($next[$item->kitchen_status] ?? null) !== $status || (float) $item->returned_quantity >= (float) $item->quantity) {
                throw ValidationException::withMessages(['status' => t('The ticket changed or this action is unavailable. Reload the ticket.', 'টিকিটটি পরিবর্তন হয়েছে অথবা এই কাজ করা যাবে না। টিকিট আবার লোড করুন।')]);
            }
            $item->update(['kitchen_status' => $status, $status.'_at' => now()]);
            $order->increment('restaurant_version');
            return $order->fresh();
        }, 3);
    }

    public function snapshot(Business $business, Order $order, ?BusinessUser $actor = null): array
    {
        $this->find($business, (int) $order->id, $actor);
        return $this->snapshots($business, collect([$order]))[0];
    }

    /** Input orders are already authorized by scope(); batch related reads for a KDS poll. */
    private function snapshots(Business $business, Collection $orders): array
    {
        if ($orders->isEmpty()) return [];
        abort_unless($orders->every(fn ($order) => (int) $order->business_id === (int) $business->id), 404);
        $items = OrderItem::where('business_id', $business->id)->whereNull('deleted_at')->whereIn('order_id', $orders->pluck('id'))
            ->with(['variant' => fn ($query) => $query->where('business_id', $business->id)
                ->with(['product' => fn ($product) => $product->where('business_id', $business->id)])])->orderBy('id')->get();
        $stations = KitchenStation::withTrashed()->where('business_id', $business->id)
            ->whereIn('id', $items->pluck('kitchen_station_id')->filter())->get()->keyBy('id');
        $tables = DiningTable::withTrashed()->where('business_id', $business->id)
            ->whereIn('id', $orders->pluck('dining_table_id')->filter())->get()->keyBy('id');
        $grouped = $items->groupBy('order_id');

        return $orders->map(function (Order $order) use ($grouped, $stations, $tables): array {
            $table = $tables->get($order->dining_table_id);
            return [
                'id' => (int) $order->id, 'order_no' => $order->order_no,
                'channel' => $order->channel, 'order_type' => $order->order_type,
                'version' => (int) $order->restaurant_version, 'service_type' => $order->service_type,
                'table' => $table ? ['name' => $table->name, 'name_bn' => $table->name_bn] : null,
                'customer_name' => $order->customer_name, 'guest_count' => (int) $order->guest_count,
                'restaurant_notes' => $order->restaurant_notes, 'delivery_status' => $order->delivery_status,
                'kitchen_tracking' => $grouped->get($order->id, collect())->contains(fn (OrderItem $item) =>
                    in_array($item->kitchen_status, ['queued', 'preparing', 'ready', 'served'], true)),
                'items' => $grouped->get($order->id, collect())->map(function (OrderItem $item) use ($stations): array {
                    $station = $stations->get($item->kitchen_station_id);
                    return [
                        'id' => (int) $item->id, 'name' => $item->name, 'name_bn' => $item->variant?->product?->name_bn,
                        'quantity' => (float) $item->quantity, 'returned_quantity' => (float) $item->returned_quantity,
                        'preparation_quantity' => max(0, round((float) $item->quantity - (float) $item->returned_quantity, 3)),
                        'kitchen_status' => $item->kitchen_status, 'kitchen_station_id' => $item->kitchen_station_id,
                        'kitchen_station_name' => $station?->name, 'kitchen_station_name_bn' => $station?->name_bn,
                        'kitchen_batch' => (int) $item->kitchen_batch, 'kitchen_note' => $item->kitchen_note,
                        'modifiers' => $item->modifier_snapshot ?? [], 'sent_at' => $item->sent_at?->toIso8601String(),
                    ];
                })->values()->all(),
            ];
        })->values()->all();
    }
}
