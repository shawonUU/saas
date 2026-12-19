<?php

namespace App\Http\Controllers\Public\Business\Admin\Restaurant\KitchenDisplay\KitchenTickets;

use App\Http\Controllers\Controller;
use App\Models\Configurations\KitchenStation;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Restaurant\KitchenDisplay\KitchenTickets\KitchenTicketService;
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantPosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class KitchenTicketController extends Controller
{
    public function __construct(private Access $access, private KitchenTicketService $kitchen) {}

    public function index(Request $request): View
    {
        $context = $this->access->check($request, 'restaurant', 'kitchen-display', 'kitchen-tickets');
        $context['title'] = t('Kitchen display', 'কিচেন ডিসপ্লে');
        $context['permissions'] = $this->access->permissions($context, 'restaurant', 'kitchen-display', 'kitchen-tickets');
        $context['stationId'] = $this->station($request);
        $context['stations'] = KitchenStation::where('business_id', $context['business']->id)->where('is_active', true)
            ->where('approval_status', 'Approved')->orderBy('name')->get();
        $context['orders'] = $this->kitchen->orders($context['business'], $context['stationId'], $context['user']);
        $context['canOrders'] = (bool) $context['modules']->firstWhere('slug', 'sales')?->menus->contains('slug', 'orders');
        $context['canPos'] = (bool) $context['modules']->firstWhere('slug', 'sales')?->menus->contains('slug', 'restaurant-pos');

        return view('public.business.admin.restaurant.kitchen-display.kitchen-tickets.index', $context);
    }

    public function data(Request $request): JsonResponse
    {
        $context = $this->access->check($request, 'restaurant', 'kitchen-display', 'kitchen-tickets');

        return response()->json(['success' => true, 'orders' => $this->kitchen->orders($context['business'], $this->station($request), $context['user'])]);
    }

    public function update(Request $request, string $business, int $order, int $item, RestaurantPosService $pos): JsonResponse
    {
        $context = $this->access->check($request, 'restaurant', 'kitchen-display', 'kitchen-tickets', 'update');
        $data = $request->validate(['version' => 'required|integer|min:1', 'status' => 'required|in:preparing,ready,served']);
        $saved = $this->kitchen->update($context['business'], $order, $item, (int) $data['version'], $data['status'], $context['user']);

        return response()->json(['success' => true, 'message' => t('Kitchen ticket updated.', 'কিচেন টিকিট হালনাগাদ হয়েছে।'), 'order' => $this->kitchen->snapshot($context['business'], $saved, $context['user'])]);
    }

    public function kot(Request $request, string $business, int $order): View
    {
        $context = $this->access->check($request, 'restaurant', 'kitchen-display', 'kitchen-tickets');
        $context['order'] = $this->kitchen->find($context['business'], $order, $context['user']);
        // Kitchen staff may print dispatched tickets, not unapproved sales drafts.
        abort_unless($context['order']->items()->where('business_id', $context['business']->id)
            ->whereNull('deleted_at')->whereNotIn('kitchen_status', ['draft', 'void'])->exists(), 404);
        $context['orderData'] = $this->kitchen->snapshot($context['business'], $context['order'], $context['user']);
        $context['branchName'] = DB::table('branches')->where('business_id', $context['business']->id)->where('id', $context['order']->branch_id)->value('name');
        $context['warehouseName'] = DB::table('warehouses')->where('business_id', $context['business']->id)->where('id', $context['order']->warehouse_id)->value('name');
        $context['backUrl'] = route('business.admin.restaurant.kitchen-display.kitchen-tickets.index');
        return view('public.business.admin.sales.restaurant-pos.kot', $context);
    }

    private function station(Request $request): ?int
    {
        $data = $request->validate(['station' => 'nullable|integer|min:1', 'station_id' => 'nullable|integer|min:1']);
        $id = $data['station'] ?? $data['station_id'] ?? null;

        return $id ? (int) $id : null;
    }
}
