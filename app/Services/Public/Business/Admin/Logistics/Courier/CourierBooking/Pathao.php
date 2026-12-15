<?php
namespace App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking;
use App\Models\Business;
use App\Models\Retail\Integration;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Models\Retail\CourierShipment;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
class Pathao {
 private function normalize(string $raw):string {return match(strtolower(str_replace([' ','-'],'_',$raw))) {'delivered','delivery_completed'=>'delivered','returned','return_to_origin'=>'returned','cancelled','canceled'=>'cancelled','in_transit','in_delivery','picked_up','on_the_way'=>'in_transit','pending','processing'=>'processing',default=>'submitted'};}
 private function api(Integration $i):string{return !empty($i->settings['sandbox'])?'https://courier-api-sandbox.pathao.com':'https://api-hermes.pathao.com';}
 private function configured(Business $b):Integration {
  $i=Integration::where('business_id',$b->id)->where('provider','pathao')->where('is_active',true)->first();
  if(!$i)throw ValidationException::withMessages(['courier'=>'Configure and enable Pathao first.']);return $i;
 }
 private function token(Integration $i):string {
  $s=$i->settings;$r=Http::acceptJson()->timeout(18)->post($this->api($i).'/aladdin/api/v1/issue-token',['client_id'=>$s['client_id'],'client_secret'=>$s['client_secret'],'username'=>$s['username'],'password'=>$s['password'],'grant_type'=>'password']);
  $token=$r->json('access_token')??$r->json('data.access_token');
  if(!$r->successful()||!is_string($token)||!$token)throw ValidationException::withMessages(['courier'=>'Pathao authorization failed. Check merchant credentials.']);return $token;
 }
 private function bookable(Business $b,int $id): Order {
  $o=Order::where('business_id',$b->id)->where('channel','online')->where('status','confirmed')->where(fn($q)=>$q->whereNull('posting_status')->orWhere(fn($x)=>$x->where('posting_status','posted')->where('approval_status','Approved')))->whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
  app(\App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability::class)->assertCourierLocation($b,$o);
  $registry=app(\App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::class);
  $module=\Illuminate\Support\Facades\DB::table('modules')->where('slug','logistics')->whereNull('deleted_at')->first();
  $menu=$module?\Illuminate\Support\Facades\DB::table('menus')->where('module_id',$module->id)->where('slug','courier')->whereNull('deleted_at')->first():null;
  $child=$menu?\Illuminate\Support\Facades\DB::table('child_menus')->where('menu_id',$menu->id)->where('slug','courier-booking')->whereNull('deleted_at')->first():null;
  $keys=array_values(array_filter([$module?'module:'.$module->id:null,$menu?'menu:'.$menu->id:null,$child?'child:'.$child->id:null]));
  if($registry->configuredWorkflow($b,$registry::FULFILLMENT)||$registry->configuredWorkflow($b,$registry::LOGISTICS_DELIVERY)||($keys&&\Illuminate\Support\Facades\DB::table('approval_workflows')->where('business_id',$b->id)->where('is_enabled',true)->whereIn('scope_key',$keys)->exists()))throw ValidationException::withMessages(['approval'=>'Courier API booking requires a dedicated approval/outbox adapter. Manual delivery changes can be submitted for approval. No booking was sent.']);
  if(\Illuminate\Support\Facades\Schema::hasTable('delivery_change_requests')&&\Illuminate\Support\Facades\DB::table('delivery_change_requests')->where('business_id',$b->id)->where('order_id',$o->id)->whereNull('deleted_at')->where('approval_status','Pending')->exists())throw ValidationException::withMessages(['approval'=>'Resolve the pending delivery change first.']);
  if(CourierShipment::where('business_id',$b->id)->where('order_id',$o->id)->exists())throw ValidationException::withMessages(['courier'=>'Shipment already submitted or state unknown. Check tracking before booking again.']);
  if(\Illuminate\Support\Facades\DB::table('sales_action_requests')->where('business_id',$b->id)->where('document_id',$o->id)->where('kind','cancel')->whereNull('deleted_at')->where('approval_status','Pending')->exists())throw ValidationException::withMessages(['approval'=>'Resolve pending cancellation before booking.']);
  if(!in_array($o->delivery_status,['pending','packed'],true))throw ValidationException::withMessages(['courier'=>'Only pending or packed orders can be booked.']);
  return $o;
 }
 public function book(Business $b,Order $o,array $details):CourierShipment {
  // Do not call a provider while holding the business transaction lock.
  if(\Illuminate\Support\Facades\DB::transactionLevel()>0)throw ValidationException::withMessages(['courier'=>'Courier booking must run outside the posting transaction.']);
  $id=(int)$o->id;
  \Illuminate\Support\Facades\DB::transaction(function()use($b,$id){Business::whereKey($b->id)->lockForUpdate()->firstOrFail();$this->bookable($b,$id);});
  $i=$this->configured($b);$token=$this->token($i);
  [$o,$shipment]=\Illuminate\Support\Facades\DB::transaction(function()use($b,$id){
   Business::whereKey($b->id)->lockForUpdate()->firstOrFail();$order=$this->bookable($b,$id);
   $shipment=CourierShipment::create(['business_id'=>$b->id,'order_id'=>$order->id,'provider'=>'pathao','status'=>'processing','request_id'=>$order->order_no]);return [$order,$shipment];
  });
  $payload=['store_id'=>(int)$i->settings['pathao_store_id'],'merchant_order_id'=>$o->order_no,'sender_name'=>$i->settings['sender_name'],'sender_phone'=>$i->settings['sender_phone'],'recipient_name'=>$o->customer_name,'recipient_phone'=>$o->customer_phone,'recipient_address'=>$o->customer_address,'recipient_city'=>(int)$details['recipient_city'],'recipient_zone'=>(int)$details['recipient_zone'],'recipient_area'=>isset($details['recipient_area'])?(int)$details['recipient_area']:null,'delivery_type'=>48,'item_type'=>2,'item_quantity'=>max(1,(int)$o->items()->sum('quantity')),'item_weight'=>(float)$details['item_weight'],'amount_to_collect'=>max(0,round((float)$o->total-(float)$o->paid-(float)$o->credited,2)),'item_description'=>'Order '.$o->order_no];
  try{$response=Http::withToken($token)->acceptJson()->timeout(25)->post($this->api($i).'/aladdin/api/v1/orders',array_filter($payload,fn($v)=>$v!==null));$json=$response->json();$consignment=data_get($json,'data.consignment_id');if(!$response->successful()||!$consignment){$shipment->update(['status'=>'unknown','response'=>json_encode(['http_code'=>$response->status(),'message'=>'No confirmed consignment returned'])]);throw ValidationException::withMessages(['courier'=>'Pathao did not confirm booking. Review merchant panel before retrying.']);}\Illuminate\Support\Facades\DB::transaction(function()use($b,$o,$shipment,$json,$consignment,$response){Business::whereKey($b->id)->lockForUpdate()->firstOrFail();$providerStatus=(string)(data_get($json,'data.order_status')??'submitted');$shipment->update(['status'=>$this->normalize($providerStatus),'consignment_id'=>(string)$consignment,'response'=>json_encode(['raw_provider_status'=>mb_substr($providerStatus,0,120)])]);$o->update(['tracking_number'=>(string)$consignment,'delivery_status'=>'packed']);});return $shipment;}
  catch(\Throwable $e){$shipment->refresh();if($shipment->status==='processing')$shipment->update(['status'=>'unknown']);throw $e;}
 }
 public function refresh(Business $b,CourierShipment $shipment):void {
  $o=Order::where('business_id',$b->id)->where('channel','online')->whereNull('deleted_at')->findOrFail($shipment->order_id);abort_unless((int)$shipment->business_id===(int)$b->id,403);app(\App\Services\Public\Business\Admin\Configurations\Branch\PrimaryWarehouseAvailability::class)->assertCourierLocation($b,$o);
  $i=$this->configured($b);if(!$shipment->consignment_id)throw ValidationException::withMessages(['courier'=>'No confirmed consignment ID; check provider dashboard.']);
  $r=Http::withToken($this->token($i))->acceptJson()->timeout(18)->get($this->api($i).'/aladdin/api/v1/orders/'.rawurlencode($shipment->consignment_id).'/info');
  if(!$r->successful())throw ValidationException::withMessages(['courier'=>'Unable to retrieve courier status.']);
  $providerStatus=(string)($r->json('data.order_status')??'submitted');$shipment->update(['status'=>$this->normalize($providerStatus),'response'=>json_encode(['raw_provider_status'=>mb_substr($providerStatus,0,120)])]);
 }
}
