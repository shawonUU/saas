<?php
namespace Tests\Feature;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{PhoneOptOut,NotificationPolicy};
use App\Services\Public\Business\Public\Ecommerce\Account\Notifications\CustomerOrderNotifications;
use App\Models\{Business,BusinessCategory,BusinessCustomer,User};
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class AdvancedNotificationIntegrationTest extends TestCase
{
    use RefreshDatabase;
    public function test_customer_keys_isolate_business_customer_order_and_request(): void
    {
        $k=CustomerOrderNotifications::key(1,2,3,'return.posted',4);$this->assertSame($k,CustomerOrderNotifications::key(1,2,3,'return.posted',4));$this->assertNotSame($k,CustomerOrderNotifications::key(2,2,3,'return.posted',4));$this->assertNotSame($k,CustomerOrderNotifications::key(1,7,3,'return.posted',4));$this->assertNotSame($k,CustomerOrderNotifications::key(1,2,3,'return.posted',5));
    }
    public function test_customer_notice_scan_is_idempotent_and_inbox_read_is_private(): void
    {
        $category=BusinessCategory::firstOrCreate(['slug'=>'retail'],['name'=>'Retail','approval_status'=>'Approved']);
        $owner=User::create(['name'=>'Shop owner','email'=>'p8owner@example.test','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>$category->id,'name'=>'Shop','domain'=>'notice-shop','approval_status'=>'Approved']);
        $customers=[];
        foreach(['one','two'] as $name){$u=User::create(['name'=>$name,'email'=>$name.'@p8.example.test','approval_status'=>'Approved']);$customers[]=BusinessCustomer::create(['user_id'=>$u->id,'business_id'=>$b->id,'name'=>$name,'email'=>$u->email,'password'=>'password123','approval_status'=>'Approved']);}
        DB::table('customer_notification_scan')->where('id',1)->update(['activated_at'=>now()->subMinute()]);
        $o=Order::create(['business_id'=>$b->id,'customer_id'=>$customers[1]->id,'order_no'=>'P8-ONE','channel'=>'online','status'=>'confirmed','delivery_status'=>'pending','subtotal'=>100,'total'=>100,'approval_status'=>'Approved']);
        $service=app(CustomerOrderNotifications::class);$service->scan();$service->scan();
        $notice=DB::table('customer_order_notifications')->where('order_id',$o->id)->where('event_type','received')->first();$this->assertNotNull($notice);
        $this->assertSame(1,DB::table('customer_order_notifications')->where('order_id',$o->id)->where('event_type','received')->count());
        $this->assertSame(0,$service->visible($b,$customers[0]->fresh())->count());
        $this->actingAs($customers[0]->fresh(),'business_customer')->post('http://notice-shop.'.config('saas.domain').'/account/notifications/'.$notice->id.'/read')->assertNotFound();
        $this->actingAs($customers[1]->fresh(),'business_customer')->post('http://notice-shop.'.config('saas.domain').'/account/notifications/'.$notice->id.'/read')->assertRedirect();
        $this->assertNotNull(DB::table('customer_order_notifications')->where('id',$notice->id)->value('read_at'));
        DB::table('orders')->where('id',$o->id)->update(['deleted_at'=>now()]);$this->assertSame(0,$service->visible($b,$customers[1]->fresh())->count());
    }
    public function test_stop_release_requires_fresh_consent_and_replay_does_not_reblock(): void
    {
        $phone='+8801700000000';$sid='SM'.str_repeat('a',32);$this->travelTo(now()->startOfSecond());$old=now()->subDay()->toDateTimeString();
        PhoneOptOut::block('sms',$phone,$sid);$this->assertFalse(PhoneOptOut::permitted('sms',$phone,$old));$this->assertTrue(PhoneOptOut::permitted('whatsapp',$phone,$old));$this->assertDatabaseMissing('notification_phone_suppressions',['phone_hash'=>$phone]);
        $this->travel(1)->minutes();$this->assertTrue(PhoneOptOut::release('sms',$phone));$this->assertFalse(PhoneOptOut::permitted('sms',$phone,$old));$this->travel(1)->minutes();$this->assertTrue(PhoneOptOut::permitted('sms',$phone,now()->toDateTimeString()));PhoneOptOut::block('sms',$phone,$sid);$this->assertTrue(PhoneOptOut::permitted('sms',$phone,now()->toDateTimeString()));$this->assertDatabaseCount('notification_phone_stop_receipts',1);
    }
    public function test_owner_report_does_not_allow_external_content_channels(): void
    {
        foreach(['automation.owner-sales','automation.owner-stock','automation.owner-finance'] as $event){$this->assertSame(['pusher'],NotificationPolicy::allowedChannels($event));$this->assertTrue(NotificationPolicy::catalog()[$event]['owner_only']);}
    }
    public function test_disabled_webhook_fails_closed(): void
    {config(['business_notifications.phone.optout_webhook_enabled'=>false]);$this->post('http://'.config('saas.domain').'/notifications/twilio/opt-out',['OptOutType'=>'STOP'])->assertNotFound();}
}
