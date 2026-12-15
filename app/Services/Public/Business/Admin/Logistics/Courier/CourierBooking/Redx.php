<?php

namespace App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking;

use App\Models\Business;
use App\Models\Retail\{Integration,CourierShipment};
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;

/** REDX merchant OpenAPI (separate from the existing Pathao implementation). */
final class Redx
{
    private function base(Integration $i): string
    {
        return !empty($i->settings['sandbox'])
            ? 'https://sandbox.redx.com.bd/v1.0.0-beta'
            : 'https://openapi.redx.com.bd/v1.0.0-beta';
    }

    public function configured(Business $business): Integration
    {
        $i=Integration::where('business_id',$business->id)->where('provider','redx')->where('is_active',true)->first();
        if (!$i || empty($i->settings['access_token']) || empty($i->settings['pickup_store_id'])) {
            throw ValidationException::withMessages(['redx'=>t('Configure REDX token and pickup store first.','প্রথমে রেডএক্স টোকেন ও পিকআপ স্টোর সেট করুন।')]);
        }
        return $i;
    }

    private function http(Integration $i)
    {
        return Http::acceptJson()->asJson()->withHeaders(['API-ACCESS-TOKEN'=>'Bearer '.$i->settings['access_token']])->timeout(22);
    }

    public function check(Business $business): bool
    {
        $i=$this->configured($business);
        $response=$this->http($i)->get($this->base($i).'/pickup/stores');
        return $response->successful();
    }

    public function book(Business $business, Order $source, array $input): CourierShipment
    {
        if (DB::transactionLevel() > 0) throw ValidationException::withMessages(['redx'=>'Courier network calls cannot run inside posting transactions.']);
        $i=$this->configured($business);
        $orderId=(int)$source->id;
        // Reserve once under business lock; never send another provider request for an ambiguous booking.
        [$order,$shipment]=DB::transaction(function()use($business,$orderId){
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $order=Order::where('business_id',$business->id)->where('channel','online')->where('status','confirmed')
                ->whereNull('deleted_at')->lockForUpdate()->findOrFail($orderId);
            app(\App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability::class)->assertCourierLocation($business,$order);
            app(\App\Services\Public\Business\Admin\Configurations\Branch\SalesLocation::class)->identity($business,$order);
            if(blank($order->customer_phone)||blank($order->customer_address)) throw ValidationException::withMessages(['redx'=>'Customer phone and address are required for courier booking.']);
            if($order->posting_status!==null && ($order->posting_status!=='posted'||$order->approval_status!=='Approved'))
                throw ValidationException::withMessages(['redx'=>'Approval and posting must finish before courier booking.']);
            if(in_array($order->delivery_status,['shipped','delivered'],true))
                throw ValidationException::withMessages(['redx'=>'This order has already been shipped.']);
            if(CourierShipment::where('business_id',$business->id)->where('order_id',$order->id)->exists())
                throw ValidationException::withMessages(['redx'=>'Another courier booking exists. Check its provider status first.']);
            if(DB::table('delivery_change_requests')->where('business_id',$business->id)->where('order_id',$order->id)->where('approval_status','Pending')->whereNull('deleted_at')->exists())
                throw ValidationException::withMessages(['redx'=>'A delivery approval is pending.']);
            if(DB::table('sales_action_requests')->where('business_id',$business->id)->where('document_id',$order->id)->where('kind','cancel')->where('approval_status','Pending')->whereNull('deleted_at')->exists())
                throw ValidationException::withMessages(['redx'=>'A cancellation is pending.']);
            $registry=app(\App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::class);
            $module=DB::table('modules')->where('slug','logistics')->whereNull('deleted_at')->first();
            $menu=$module?DB::table('menus')->where('module_id',$module->id)->where('slug','courier')->whereNull('deleted_at')->first():null;
            $child=$menu?DB::table('child_menus')->where('menu_id',$menu->id)->where('slug','courier-booking')->whereNull('deleted_at')->first():null;
            $scopes=array_values(array_filter([$module?'module:'.$module->id:null,$menu?'menu:'.$menu->id:null,$child?'child:'.$child->id:null]));
            if($registry->configuredWorkflow($business,$registry::FULFILLMENT)
                || $registry->configuredWorkflow($business,$registry::LOGISTICS_DELIVERY)
                || ($scopes&&DB::table('approval_workflows')->where('business_id',$business->id)->where('is_enabled',true)->whereIn('scope_key',$scopes)->exists()))
                throw ValidationException::withMessages(['redx'=>'Courier API booking requires a dedicated approval/outbox adapter for active workflows.']);
            $shipment=CourierShipment::create(['business_id'=>$business->id,'order_id'=>$order->id,'provider'=>'redx',
                'request_id'=>$order->order_no,'status'=>'processing']);
            return [$order,$shipment];
        },3);
        $cod=max(0, round((float)$order->total-(float)$order->paid-(float)$order->credited,2));
        $payload=[
            'customer_name'=>$order->customer_name ?: 'Customer',
            'customer_phone'=>$order->customer_phone,
            'customer_address'=>$order->customer_address,
            'delivery_area_id'=>(int)$input['delivery_area_id'],
            'delivery_area'=>$input['delivery_area'],
            'pickup_store_id'=>(int)$i->settings['pickup_store_id'],
            'merchant_invoice_id'=>$order->order_no,
            'cash_collection_amount'=>$cod,
            'parcel_weight'=>(float)$input['item_weight'],
            'value'=>(float)$order->total,
            'instruction'=>trim((string)($input['instruction']??'')),
            'is_closed_box'=>false,
            'parcel_details_json'=>$order->items()->where('business_id',$business->id)->get()
               ->map(fn($line)=>['name'=>(string)$line->name,'value'=>(float)$line->line_total,'category'=>'Product'])->all(),
        ];
        try {
            $response=$this->http($i)->post($this->base($i).'/parcel',$payload);
            $body=$response->json();
            $tracking=data_get($body,'tracking_id')??data_get($body,'data.tracking_id')??data_get($body,'parcel.tracking_id')??data_get($body,'data.tracking_number');
            if(!$response->successful() || !is_scalar($tracking) || !trim((string)$tracking)) {
                $shipment->update(['status'=>'unknown','response'=>json_encode(['http_code'=>$response->status(),'message'=>'Provider did not return a confirmed tracking ID'])]);
                throw ValidationException::withMessages(['redx'=>'REDX booking outcome is unknown. Check the merchant dashboard before retrying.']);
            }
            DB::transaction(function()use($business,$order,$shipment,$tracking){
                Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
                $shipment->update(['status'=>'submitted','consignment_id'=>(string)$tracking,'response'=>json_encode(['booking'=>'confirmed'])]);
                Order::where('business_id',$business->id)->whereKey($order->id)->update(['tracking_number'=>(string)$tracking,'delivery_status'=>'packed']);
            },3);
            return $shipment->fresh();
        } catch (\Throwable $e) {
            if ($shipment->fresh()->status==='processing') $shipment->update(['status'=>'unknown']);
            throw $e;
        }
    }

    public function refresh(Business $business, CourierShipment $shipment): void
    {
        abort_unless((int)$shipment->business_id===(int)$business->id&&$shipment->provider==='redx',403);
        if(!$shipment->consignment_id)throw ValidationException::withMessages(['redx'=>'Tracking ID is not confirmed. Verify in merchant panel.']);
        $i=$this->configured($business);
        $response=$this->http($i)->get($this->base($i).'/parcel/track/'.rawurlencode($shipment->consignment_id));
        if(!$response->successful())throw ValidationException::withMessages(['redx'=>'Unable to fetch REDX tracking.']);
        $raw=(string)(data_get($response->json(),'data.status')??data_get($response->json(),'status')??'unknown');
        $normalized=match(strtolower(str_replace(' ','_',$raw))) {
            'delivered','delivery_completed'=>'delivered',
            'returned','return_to_origin'=>'returned',
            'cancelled','canceled'=>'cancelled',
            'in_transit','picked_up','on_the_way','out_for_delivery'=>'in_transit',
            default=>'submitted',
        };
        // Preserve raw carrier status inside response metadata; internal status is finite.
        $shipment->update(['status'=>$normalized,'response'=>json_encode(['raw_provider_status'=>mb_substr($raw,0,120)])]);
    }
}
