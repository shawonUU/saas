<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\BusinessCustomer;
use App\Models\BusinessRole;
use App\Models\BusinessUser;
use App\Models\Configurations\Product;
use App\Models\Configurations\Variant;
use App\Models\Retail\CourierShipment;
use App\Models\Retail\Integration;
use App\Models\User;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderApprovalService;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Logistics\Courier\CourierBooking\Pathao;
use App\Services\Public\Business\Admin\Logistics\Delivery\DeliveryList\DeliveryWorkflow;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Uses an isolated migrated SQLite database without a test transaction, as provider calls must be outside locks. */
class CourierDeliveryBookingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A fresh private in-memory connection needs no rollback migration and no outer test transaction.
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','database.connections.sqlite.url'=>null]);
        DB::purge('sqlite');
        $this->artisan('migrate',['--force'=>true])->assertExitCode(0);
    }

    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'courier-owner@test.local','approval_status'=>'Approved']);
        $business=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','retail')->value('id'),
            'name'=>'Courier shop','domain'=>'courier-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role=BusinessRole::create(['business_id'=>$business->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $actor=BusinessUser::create(['business_id'=>$business->id,'user_id'=>$owner->id,'role_id'=>$role->id,'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $customer=BusinessCustomer::create(['business_id'=>$business->id,'user_id'=>$owner->id,'name'=>'Buyer','email'=>'courier-buyer@test.local','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$business->id,'name'=>'Parcel','sku'=>'PARCEL','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true]);
        $variant=Variant::create(['business_id'=>$business->id,'product_id'=>$product->id,'sku'=>'PARCEL-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true]);
        DB::transaction(fn()=>app(Inventory::class)->move($business,$variant,10,'opening',70,'opening',$variant->id));
        $order=app(OnlineOrderApprovalService::class)->checkout($business,['request_key'=>(string)Str::uuid(),'payment_choice'=>'cod',
            'customer_id'=>$customer->id,'customer_name'=>'Buyer','customer_phone'=>'01700000000','customer_address'=>'Road 1, Mirpur, Dhaka',
            'items'=>[['variant_id'=>$variant->id,'quantity'=>2]]]);
        Integration::create(['business_id'=>$business->id,'provider'=>'pathao','is_active'=>true,'settings'=>[
            'sandbox'=>true,'client_id'=>'test-client','client_secret'=>'test-secret','username'=>'test-user','password'=>'test-password',
            'pathao_store_id'=>1,'sender_name'=>'Test sender','sender_phone'=>'01800000000',
        ]]);
        return [$business,$actor,$order];
    }

    private function details(): array
    {
        return ['pathao_address_mode'=>'auto','item_weight'=>0.5,'instruction'=>'Call the recipient before delivery'];
    }

    public function test_booking_requires_ready_and_keeps_provider_acceptance_separate_from_dispatch(): void
    {
        [$business,$actor,$order]=$this->fixture();
        Http::fake([
            '*/issue-token'=>Http::response(['access_token'=>'test-token']),
            '*/orders'=>Http::response(['data'=>['consignment_id'=>'PTH-1','order_status'=>'Pending']]),
            '*/info'=>Http::response(['data'=>['order_status'=>'Delivered']]),
        ]);
        $service=app(Pathao::class);
        try {$service->book($business,$order,$this->details());$this->fail('Pending order booked.');}
        catch(ValidationException $error){$this->assertArrayHasKey('courier',$error->errors());}
        Http::assertNothingSent();$this->assertDatabaseCount('courier_shipments',0);
        app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);
        $shipment=$service->book($business,$order,$this->details());
        $this->assertSame('submitted',$shipment->status);$this->assertSame('PTH-1',$shipment->consignment_id);
        $this->assertSame('ready',$order->refresh()->delivery_status);$this->assertSame('Pathao',$order->courier_name);
        $this->assertSame('PTH-1',$order->tracking_number);$this->assertNull($order->dispatched_at);
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/orders')
            && !isset($request['recipient_city'])&&!isset($request['recipient_zone'])&&!isset($request['recipient_area'])
            && $request['amount_to_collect']==200&&$request['special_instruction']==='Call the recipient before delivery');
        $service->refresh($business,$shipment);
        $this->assertSame('delivered',$shipment->fresh()->status);
        $this->assertSame('ready',$order->refresh()->delivery_status);$this->assertEquals(0,$order->paid);
        $this->assertDatabaseCount('payments',0);$this->assertDatabaseCount('journals',1);
    }

    public function test_uncertain_provider_outcome_reserves_once_and_prevents_blind_retry(): void
    {
        [$business,$actor,$order]=$this->fixture();app(DeliveryWorkflow::class)->markReady($business,$actor,$order->id);
        Http::fake(['*/issue-token'=>Http::response(['access_token'=>'test-token']),'*/orders'=>Http::response(['message'=>'Timeout'],503)]);
        $service=app(Pathao::class);
        for($attempt=0;$attempt<2;$attempt++) {
            try {$service->book($business,$order,$this->details());$this->fail('Uncertain booking accepted.');}
            catch(ValidationException $error){$this->assertNotEmpty($error->errors());}
        }
        Http::assertSentCount(2); // One authorization + one parcel request; second click made no external request.
        $this->assertDatabaseCount('courier_shipments',1);
        $this->assertSame('unknown',CourierShipment::firstOrFail()->status);
        $this->assertSame('ready',$order->refresh()->delivery_status);$this->assertNull($order->tracking_number);
        $this->assertDatabaseCount('payments',0);
    }
}
