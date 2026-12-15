<?php

namespace App\Http\Controllers\Public\Business\Admin\Logistics\Courier\CourierBooking;

use App\Http\Controllers\Controller;
use App\Models\Retail\CourierShipment;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Shared\Lists;
use App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking\{Pathao,Redx};
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderService;
use Illuminate\Http\Request;

class CourierController extends Controller
{
    private function context(Request $r,Access $a,string $action='view'): array
    {
        return $a->check($r,...[...($r->routeIs('business.admin.logistics.*')
            ?['logistics','courier','courier-booking']:['ecommerce','online-orders','fulfillment']),$action]);
    }
    public function index(Request $r,Access $a)
    {
        $v=$this->context($r,$a);
        $v['records']=Lists::page(CourierShipment::where('business_id',$v['business']->id)
            ->whereIn('order_id',app(OnlineOrderService::class)->orderIds($v['business'],$v['user'])),
            $r,['id'=>'number','order_id'=>'number','provider'=>'text','consignment_id'=>'text','status'=>'text','created_at'=>'date']);
        $v['orders']=app(OnlineOrderService::class)->workspace($v['business'],$v['user'])
            ->where('status','confirmed')->where(fn($q)=>$q->whereNull('posting_status')->orWhere(fn($x)=>$x->where('posting_status','posted')->where('approval_status','Approved')))
            ->whereNotIn('id',CourierShipment::where('business_id',$v['business']->id)->select('order_id'))
            ->with('items')->latest()->limit(150)->get();
        $v['integrations']=\App\Models\Retail\Integration::where('business_id',$v['business']->id)->where('is_active',true)->whereIn('provider',['pathao','redx'])->pluck('provider')->all();
        return view('public.business.admin.retail.courier.index',$v);
    }
    public function book(Request $r,Access $a,Pathao $pathao,Redx $redx)
    {
        $v=$this->context($r,$a,'create');
        $d=$r->validate([
            'order_id'=>'required|integer','provider'=>'required|in:pathao,redx',
            'recipient_city'=>'required_if:provider,pathao|nullable|integer|min:1',
            'recipient_zone'=>'required_if:provider,pathao|nullable|integer|min:1',
            'recipient_area'=>'nullable|integer|min:1',
            'delivery_area_id'=>'required_if:provider,redx|nullable|integer|min:1',
            'delivery_area'=>'required_if:provider,redx|nullable|string|max:180',
            'item_weight'=>'required|numeric|between:0.1,50',
            'instruction'=>'nullable|string|max:255',
        ]);
        $order=app(OnlineOrderService::class)->workspace($v['business'],$v['user'])->where('status','confirmed')->findOrFail($d['order_id']);
        if($d['provider']==='redx') $redx->book($v['business'],$order,$d);
        else $pathao->book($v['business'],$order,$d);
        return back()->with('success',t('Courier booking submitted.','কুরিয়ার বুকিং জমা হয়েছে।'));
    }
    public function refresh(Request $r,string $business,int $record,Access $a,Pathao $pathao,Redx $redx)
    {
        $v=$this->context($r,$a,'update');
        $shipment=CourierShipment::where('business_id',$v['business']->id)
            ->whereIn('order_id',app(OnlineOrderService::class)->orderIds($v['business'],$v['user']))->findOrFail($record);
        if($shipment->provider==='redx')$redx->refresh($v['business'],$shipment);
        elseif($shipment->provider==='pathao')$pathao->refresh($v['business'],$shipment);
        else abort(422,t('Unknown courier provider.','অজানা কুরিয়ার।'));
        return back()->with('success',t('Courier status refreshed.','কুরিয়ার স্ট্যাটাস আপডেট হয়েছে।'));
    }
    public function resetUnknown(Request $r,string $business,int $record,Access $a)
    {
        $v=$this->context($r,$a,'delete');
        $shipment=CourierShipment::where('business_id',$v['business']->id)
            ->whereIn('order_id',app(OnlineOrderService::class)->orderIds($v['business'],$v['user']))->findOrFail($record);
        abort_unless($shipment->status==='unknown'&&!$shipment->consignment_id,422,'Only unknown bookings without a consignment can be cleared.');
        $r->validate(['provider_checked'=>'accepted']);
        $shipment->delete();
        return back()->with('success',t('Unknown booking cleared after checking merchant panel.','মার্চেন্ট যাচাইয়ের পর বুকিং রিসেট হয়েছে।'));
    }
}
