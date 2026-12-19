<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, BusinessCustomer, BusinessRole, BusinessUser, User};
use App\Models\Configurations\{Product, Variant};
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Ecommerce\OnlineOrders\OnlineOrderList\OnlineOrderApprovalService;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Sales\Orders\SalesOrderApprovalService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Real HTTP rendering and operations; no courier provider or real customer is contacted. */
class SalesDeliveryScreensTest extends TestCase
{
    use RefreshDatabase;

    private function screen(string $url, string $label, string $capture): void
    {
        $response = $this->get($url)->assertOk()->assertSee($label);
        if ($directory = getenv('WORKFLOW_PREVIEW_DIR')) {
            if (!is_dir($directory)) mkdir($directory, 0755, true);
            file_put_contents($directory.'/'.$capture.'.html', $response->getContent());
        }
    }

    public function test_admin_screens_render_and_http_delivery_actions_retain_one_financial_sale(): void
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner = User::create(['name'=>'Store Manager','email'=>'screen-owner@example.test','approval_status'=>'Approved']);
        $business = Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','retail')->value('id'),
            'name'=>'Demo Store','domain'=>'workflow-screens','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role = BusinessRole::create(['business_id'=>$business->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $actor = BusinessUser::create(['business_id'=>$business->id,'user_id'=>$owner->id,'role_id'=>$role->id,
            'name'=>'Store Manager','email'=>$owner->email,'password'=>'test-only-secret','approval_status'=>'Approved']);
        $customer = BusinessCustomer::create(['business_id'=>$business->id,'user_id'=>$owner->id,'name'=>'Demo Customer',
            'email'=>'screen-buyer@example.test','phone'=>'01700000000','approval_status'=>'Approved']);
        $product = Product::create(['business_id'=>$business->id,'name'=>'Everyday Gift Box','sku'=>'SCREEN-BOX','price'=>600,'cost'=>350,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant = Variant::create(['business_id'=>$business->id,'product_id'=>$product->id,'sku'=>'SCREEN-BOX-1','price'=>600,'cost'=>350,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        DB::transaction(fn()=>app(Inventory::class)->move($business,$variant,20,'opening',350,'opening',$variant->id));
        $this->actingAs($actor,'business_admin');
        $order = app(SalesOrderApprovalService::class)->submit($business,$actor,[
            'request_key'=>(string)Str::uuid(),'service_type'=>'delivery','customer_id'=>$customer->id,
            'customer_name'=>'Demo Customer','customer_phone'=>'01700000000','customer_address'=>'House 12, Road 4, Dhaka',
            'shipping'=>60,'pay_amount'=>0,'items'=>[['variant_id'=>$variant->id,'quantity'=>2]],
        ]);
        app(OnlineOrderApprovalService::class)->checkout($business,[
            'request_key'=>(string)Str::uuid(),'customer_id'=>$customer->id,'customer_name'=>'Online Buyer',
            'customer_phone'=>'01800000000','customer_address'=>'Road 8, Dhaka','payment_choice'=>'cod',
            'items'=>[['variant_id'=>$variant->id,'quantity'=>1]],
        ]);
        $base = 'http://admin.workflow-screens.saas.test';
        $this->screen($base.'/sales/create-order','Create Order','create-order');
        $this->screen($base.'/sales/orders','All Orders','all-orders');
        $this->screen($base.'/sales/online-orders','Online Orders','online-orders');
        $this->screen($base.'/sales/orders/details/'.$order->id,$order->order_no,'order-detail');
        $this->post($base.'/sales/orders/'.$order->id.'/ready-delivery')->assertRedirect();
        $this->assertSame('ready',$order->fresh()->delivery_status);
        $delivery = $base.'/logistics/delivery/delivery-list';
        $this->screen($delivery,'Delivery','delivery-list');
        $this->screen($delivery.'/'.$order->id,'Next delivery action','delivery-detail');
        $this->screen($delivery.'/'.$order->id.'/print','Packing','packing-slip');
        foreach (['packed','shipped','delivered'] as $state) {
            $this->put($delivery.'/'.$order->id,[
                'request_key'=>(string)Str::uuid(),'expected_version'=>$order->fresh()->delivery_version,
                'delivery_status'=>$state,'delivery_method'=>'own_rider','rider_name'=>'Demo Rider','rider_phone'=>'01900000000',
                'reason'=>$state==='delivered'?'Received by customer':null,
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($state,$order->fresh()->delivery_status);
        }
        $this->screen($base.'/logistics/cod/cod-collection','COD','cod-collections');
        $this->screen($base.'/logistics/reports/delivery-report','Delivery Report','delivery-report');
        $this->screen($base.'/logistics/courier/courier-booking','Courier','courier-booking');
        $this->screen($base.'/sales/returns/create?order_id='.$order->id,'Return','return-create');
        $this->screen($base.'/sales/returns','Return','returns-list');
        $this->assertEquals(0,$order->fresh()->paid);
        $this->assertSame(1,DB::table('journals')->where('source_type','order')->where('source_id',$order->id)->count());
        $this->assertEquals(17,$variant->fresh()->stock);
        $this->withSession(['portal_lang'=>'bn']);
        $this->screen($base.'/sales/create-order','অর্ডার তৈরি','create-order-bn');
        $this->screen($base.'/sales/orders','সকল অর্ডার','all-orders-bn');
        $this->screen($delivery,'ডেলিভারি ব্যবস্থাপনা','delivery-list-bn');
    }
}
