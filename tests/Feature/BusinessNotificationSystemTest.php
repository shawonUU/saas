<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Supplier,Variant};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Services\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderService;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use App\Services\Public\Business\Admin\Settings\Notifications\{NotificationService,NotificationChannels,NotificationRoutes};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchRoutePolicy;

class BusinessNotificationSystemTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'doc-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Doc shop','domain'=>'doc-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $maker=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$owner->id,'role_id'=>$ownerRole->id,'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approval=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        $approvers=[];
        foreach([1,2] as $n){
            $u=User::create(['name'=>'Reviewer '.$n,'email'=>'doc-review-'.$n.'@test.local','approval_status'=>'Approved']);
            $person=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$staffRole->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
            BusinessUserAccess::create(['business_user_id'=>$person->id,'module_id'=>$approval->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
            $approvers[]=$person;
        }
        $supplier=Supplier::create(['business_id'=>$b->id,'name'=>'Supplier','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        return [$b,$maker,$approvers[0],$approvers[1],$supplier,$variant];
    }
    private function workflow(Business $b,string $menuSlug,array $people): ApprovalWorkflow
    {
        $module=Module::where('slug','purchase')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug',$menuSlug)->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'scope_key'=>'menu:'.$menu->id,'name'=>$menuSlug,'is_enabled'=>true]);
        foreach($people as $i=>$person) $workflow->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
        return $workflow;
    }
    private function queue(string $table,int $id): ApprovalRequest { return ApprovalRequest::where('subject_table',$table)->where('subject_id',(string)$id)->firstOrFail(); }
    private function noPosting(): void { $this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('payments',0); }
    private function submit(): array
    {
        [$b,$maker,$first,$second,$supplier,$variant]=$this->fixture();
        $this->workflow($b,'purchase-orders',[$first,$second]);
        $po=app(PurchaseOrderService::class)->createDraft($b,$maker,['request_key'=>(string)Str::uuid(),'intent'=>'submit','supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>10,'cost'=>70]]]);
        return [$b,$maker,$first,$second,$this->queue('purchase_orders',$po->id)];
    }
    public function test_approval_notifications_are_deduplicated_and_follow_steps(): void
    {
        [$b,$maker,$first,$second,$q]=$this->submit();$service=app(NotificationService::class);
        $service->importPending();$service->importPending();
        $this->assertSame(1,$service->visible($b,$first)->count());$this->assertSame(0,$service->visible($b,$second)->count());$this->assertSame(0,$service->visible($b,$maker)->count());
        app(ApprovalEngine::class)->decide($b,$first,$q->id,'Approved',null,1);$service->importPending();
        $this->assertSame(1,$service->visible($b,$second)->count());$this->assertSame(0,$service->visible($b,$maker)->count());$this->noPosting();
        app(ApprovalEngine::class)->decide($b,$second,$q->id,'Approved',null,2);$service->importPending();$service->importPending();
        $this->assertSame(1,$service->visible($b,$maker)->count());$this->assertDatabaseCount('notifications',3);$this->assertDatabaseCount('business_notification_deliveries',0);$this->noPosting();
    }
    public function test_read_state_is_synced_both_ways_and_other_user_cannot_read(): void
    {
        [$b,$maker,$first,$second]=$this->submit();$service=app(NotificationService::class);$service->importPending();
        $id=$service->visible($b,$first)->firstOrFail()->id;
        try{$service->read($b,$second,$id);$this->fail('Another user marked the notification read.');}catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){}
        $this->assertSame(1,$service->visible($b,$first)->whereNull('read_at')->count());
        $service->read($b,$first,$id);$this->assertSame(0,$service->visible($b,$first)->whereNull('read_at')->count());
        $this->assertSame(0,DB::table('approval_events')->where('recipient_id',$first->id)->whereNull('read_at')->count());
    }
    public function test_existing_approval_read_marks_bell_notification_read(): void
    {
        [$b,$maker,$first]=$this->submit();$service=app(NotificationService::class);$service->importPending();
        DB::table('approval_events')->where('business_id',$b->id)->where('recipient_id',$first->id)->update(['read_at'=>now()]);
        $service->syncReadHistory($b,$first);$this->assertSame(0,$service->visible($b,$first)->whereNull('read_at')->count());
    }
    public function test_rollback_does_not_publish_approval_event(): void
    {
        [$b,$maker,$first,$second,$q]=$this->submit();$service=app(NotificationService::class);$service->importPending();
        try{DB::transaction(function()use($q,$second){app(\App\Services\Public\Business\Admin\Approval\Core\ApprovalHistory::class)->event($q,$second->id,'assigned','rollback-test');throw new \RuntimeException('test rollback');});}catch(\RuntimeException $e){$this->assertSame('test rollback',$e->getMessage());}
        $service->importPending();$this->assertSame(0,$service->visible($b,$second)->count());$this->assertDatabaseCount('notifications',1);
    }
    public function test_revoked_approval_permission_hides_existing_notification(): void
    {
        [$b,$maker,$first]=$this->submit();$service=app(NotificationService::class);$service->importPending();
        $this->assertSame(1,$service->visible($b,$first)->count());
        $first->accesses()->update(['can_view'=>false]);
        $this->assertSame(0,$service->visible($b,$first)->count());
    }
    public function test_legacy_history_import_does_not_generate_provider_delivery(): void
    {
        [$b,$maker,$first]=$this->submit();config(['business_notifications.email.enabled'=>true]);$first->update(['email_verified_at'=>now()]);DB::table('business_notification_preferences')->insert(['business_id'=>$b->id,'business_user_id'=>$first->id,'email'=>true,'created_at'=>now(),'updated_at'=>now()]);DB::table('approval_events')->update(['notification_delivery_requested'=>false]);
        app(NotificationService::class)->importPending();$this->assertDatabaseCount('notifications',1);$this->assertDatabaseCount('business_notification_deliveries',0);
    }
    public function test_mobile_device_requires_account_and_session_and_explicit_reenable(): void
    {
        [$b,$maker,$first,$second]=$this->submit();
        $devices=app(\App\Services\Public\Business\Admin\Settings\Notifications\MobilePushDevices::class);
        $token=str_repeat('fcm_test_token_',8);$devices->register($b,$first,'session-a','android',$token);
        $devices->register($b,$first,'session-a','android',$token);
        $this->assertDatabaseCount('business_mobile_push_devices',1);
        $this->assertDatabaseMissing('business_mobile_push_devices',['encrypted_token'=>$token]);
        $this->assertTrue($devices->refresh($b,$first,'session-a',$token));
        $this->assertFalse($devices->refresh($b,$first,'session-b',$token));
        $this->assertFalse($devices->refresh($b,$second,'session-a',$token));
        try{$devices->register($b,$second,'session-b','android',$token);$this->fail('Another account claimed a token.');}catch(HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $devices->revokeAll($b,$second);$this->assertTrue($devices->refresh($b,$first,'session-a',$token));
        $devices->revokeAll($b,$first);$this->assertFalse($devices->refresh($b,$first,'session-a',$token));
        $devices->register($b,$first,'session-a','android',$token);
        DB::table('business_mobile_push_devices')->update(['expires_at'=>now()->subMinute()]);
        $this->assertFalse($devices->refresh($b,$first,'session-a',$token));
    }
    public function test_mobile_push_queue_and_provider_unregistered_response(): void
    {
        [$b,$maker,$first]=$this->submit();
        $devices=app(\App\Services\Public\Business\Admin\Settings\Notifications\MobilePushDevices::class);
        $file=tempnam(sys_get_temp_dir(),'fcm-test-');
        try{
            $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
            $this->assertTrue(openssl_pkey_export($key,$pem));
            file_put_contents($file,json_encode(['type'=>'service_account','client_email'=>'test@fake-project.iam.gserviceaccount.com','private_key'=>$pem]));
            config(['business_notifications.mobile_push'=>['enabled'=>true,'project_id'=>'fake-project','credentials'=>$file]]);
            \Illuminate\Support\Facades\Http::preventStrayRequests();
            \Illuminate\Support\Facades\Http::fake([
                'https://oauth2.googleapis.com/token'=>\Illuminate\Support\Facades\Http::response(['access_token'=>'test-access','expires_in'=>3600]),
                'https://fcm.googleapis.com/v1/projects/fake-project/messages:send'=>\Illuminate\Support\Facades\Http::response(['error'=>['details'=>[['@type'=>'type.googleapis.com/google.firebase.fcm.v1.FcmError','errorCode'=>'UNREGISTERED']]]],404),
            ]);
            $token=str_repeat('mobile_token_',8);$devices->register($b,$first,'session-a','android',$token);
            $service=app(NotificationService::class);$service->importPending();$service->importPending();
            \Illuminate\Support\Facades\Http::assertNothingSent();
            $this->assertDatabaseCount('notifications',1);$this->assertDatabaseCount('business_notification_deliveries',1);
            $delivery=DB::table('business_notification_deliveries')->where('channel','mobile_push')->first();$this->assertNotNull($delivery);
            $notice=$service->visible($b,$first)->firstOrFail();
            $this->assertSame('expired',app(NotificationChannels::class)->send($delivery,$b,$first,$notice));
            \Illuminate\Support\Facades\Http::assertSentCount(2);
            \Illuminate\Support\Facades\Http::assertSent(fn($request)=>$request->url()==='https://fcm.googleapis.com/v1/projects/fake-project/messages:send'&&$request['message']['token']===$token&&$request['message']['data']===['type'=>'erp.notifications.changed']);
            $this->assertFalse($devices->refresh($b,$first,'session-a',$token));
            $this->assertSame('skipped',app(NotificationChannels::class)->send($delivery,$b,$first,$notice));
            \Illuminate\Support\Facades\Http::assertSentCount(2);$this->noPosting();
        }finally{if(is_file($file))unlink($file);}
    }
    public function test_phase5_approval_rule_keeps_workflow_recipient_and_rechecks_mute_before_send(): void
    {
        [$b,$maker,$first,$second]=$this->submit();
        config(['business_notifications.email.enabled'=>true]);$first->update(['email_verified_at'=>now()]);
        DB::table('business_notification_preferences')->insert(['business_id'=>$b->id,'business_user_id'=>$first->id,'email'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('business_notification_rules')->insert(['business_id'=>$b->id,'event_type'=>'approval.assigned','enabled'=>false,'recipient_mode'=>'selected','recipient_user_ids'=>json_encode([$second->id]),'channels'=>json_encode(['email']),'priority'=>2,'title'=>'Review required','title_bn'=>'পর্যালোচনা প্রয়োজন','message'=>'Please review: {message}','updated_by'=>$maker->id,'created_at'=>now(),'updated_at'=>now()]);
        $service=app(NotificationService::class);$service->importPending();
        $notice=$service->visible($b,$first)->firstOrFail();$this->assertSame('Review required',$notice->data['title']);$this->assertSame(2,$notice->data['priority']);$this->assertSame(0,$service->visible($b,$second)->count());
        $delivery=DB::table('business_notification_deliveries')->where('notification_id',$notice->id)->where('channel','email')->first();$this->assertNotNull($delivery);$this->assertSame(2,(int)$delivery->priority);
        DB::table('business_notification_event_mutes')->insert(['business_id'=>$b->id,'business_user_id'=>$first->id,'event_type'=>'approval.assigned','created_at'=>now(),'updated_at'=>now()]);
        \Illuminate\Support\Facades\Mail::fake();$this->assertSame('skipped',app(NotificationChannels::class)->send($delivery,$b,$first,$notice));
        $this->assertSame(1,$service->visible($b,$first)->count());$this->noPosting();
    }
    public function test_settings_notification_pages_and_legacy_bookmarks(): void
    {
        [$business, $owner] = $this->fixture();
        $host = 'http://admin.'.$business->domain.'.'.config('saas.domain');
        $personal = $host.'/settings/notifications/my-notifications';
        $management = $host.'/settings/notifications/notification-management';
        $old = $host.'/settings/business/notifications';

        $this->actingAs($owner, 'business_admin');
        $this->get($personal)->assertOk()->assertViewIs('public.business.admin.settings.notifications.my-notifications.index');
        $this->get($management)->assertOk()->assertViewIs('public.business.admin.settings.notifications.notification-management.index');
        $this->get($old.'?status=unread')->assertRedirect($personal.'?status=unread');
        $this->get($old.'/management?module=settings')->assertRedirect($management.'?module=settings');
    }

    public function test_personal_leaf_permission_does_not_grant_business_management(): void
    {
        [$business, , $reviewer] = $this->fixture();
        $host = 'http://admin.'.$business->domain.'.'.config('saas.domain');
        $personal = $host.'/settings/notifications/my-notifications';
        $management = $host.'/settings/notifications/notification-management';
        $old = $host.'/settings/business/notifications';

        $this->actingAs($reviewer, 'business_admin');
        $this->get($personal)->assertForbidden();
        $this->getJson($personal.'/latest')->assertOk();
        $this->getJson($old.'/latest')->assertOk();
        $this->post($old.'/preferences', ['email' => 1])->assertForbidden();

        $settings = Module::where('slug', 'settings')->firstOrFail();
        $menu = $settings->menus()->where('slug', 'notifications')->firstOrFail();
        $child = $menu->children()->where('slug', 'my-notifications')->firstOrFail();
        BusinessUserAccess::create([
            'business_user_id' => $reviewer->id, 'module_id' => $settings->id, 'menu_id' => $menu->id,
            'child_menu_id' => $child->id, 'can_view' => true, 'is_active' => true, 'approval_status' => 'Approved',
        ]);
        $this->get($personal)->assertOk();
        $this->post($personal.'/event-mute', ['event' => 'approval.assigned', 'muted' => 1])->assertRedirect();
        $mute = ['business_id' => $business->id, 'business_user_id' => $reviewer->id, 'event_type' => 'approval.assigned'];
        $this->assertDatabaseHas('business_notification_event_mutes', $mute);
        $this->post($old.'/event-mute', ['event' => 'approval.assigned', 'muted' => 0])->assertRedirect();
        $this->assertDatabaseMissing('business_notification_event_mutes', $mute);
        $this->get($management)->assertForbidden();
        $this->post($management.'/automation')->assertForbidden();
        $this->post($old.'/management')->assertForbidden();
    }

    public function test_phase5_non_owner_cannot_open_management(): void
    {
        [$b,$maker,$first]=$this->submit();$request=\Illuminate\Http\Request::create('/settings/notifications/notification-management','GET');$request->attributes->set('current_business',$b->fresh());$request->setUserResolver(fn($guard=null)=>$first->fresh());
        $controller=app(\App\Http\Controllers\Public\Business\Admin\Settings\Notifications\NotificationManagement\NotificationManagementController::class);
        try{$controller->index($request);$this->fail('Non-owner reached notification management.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }
    public function test_endpoint_allowlist_and_explicit_personal_routes(): void
    {
        foreach(['http://fcm.googleapis.com/x','https://127.0.0.1/x','https://fcm.googleapis.com.evil.example/x','https://user@fcm.googleapis.com/x','https://fcm.googleapis.com:8443/x'] as $url)$this->assertFalse(NotificationChannels::allowedEndpoint($url));
        $this->assertTrue(NotificationChannels::allowedEndpoint('https://fcm.googleapis.com/fcm/send/example'));
        foreach(NotificationRoutes::personalWrites() as $name)$this->assertSame('personal',BranchRoutePolicy::classify($name));
        $this->assertSame('legacy-primary',BranchRoutePolicy::classify('business.admin.settings.notifications.my-notifications.unknown'));
        foreach(NotificationRoutes::managementWrites() as $name)$this->assertSame('management',BranchRoutePolicy::classify($name));
    }
    public function test_paid_phone_channels_require_verified_consent_and_do_not_resend_revoked_targets(): void
    {
        [$b,$maker,$first,$second,$supplier,$variant]=$this->fixture();
        $this->workflow($b,'purchase-orders',[$first,$second]);
        $sid='VE'.str_repeat('a',32);$serviceSid='VA'.str_repeat('b',32);$account='AC'.str_repeat('c',32);$phone='+8801700000000';
        config(['business_notifications.phone'=>['verify_enabled'=>true,'sms_enabled'=>true,'whatsapp_enabled'=>true,'account_sid'=>$account,'api_key_sid'=>'SK'.str_repeat('d',32),'api_key_secret'=>'test-secret','verify_service_sid'=>$serviceSid,'sms_service_sid'=>'MG'.str_repeat('e',32),'whatsapp_service_sid'=>'MG'.str_repeat('f',32),'whatsapp_from'=>'whatsapp:+15555550100','whatsapp_content_sid'=>'HX'.str_repeat('1',32),'allowed_prefixes'=>'+8801','daily_verification_limit'=>10,'daily_message_limit'=>10]]);
        $contacts=app(\App\Services\Public\Business\Admin\Settings\Notifications\PhoneNotificationContacts::class);$provider=app(\App\Services\Public\Business\Admin\Settings\Notifications\TwilioNotificationProvider::class);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake([
            'https://verify.twilio.com/v2/Services/'.$serviceSid.'/Verifications'=>\Illuminate\Support\Facades\Http::response(['sid'=>$sid,'to'=>$phone,'status'=>'pending','service_sid'=>$serviceSid]),
            'https://verify.twilio.com/v2/Services/'.$serviceSid.'/VerificationCheck'=>\Illuminate\Support\Facades\Http::response(['sid'=>$sid,'to'=>$phone,'status'=>'approved','service_sid'=>$serviceSid]),
            'https://api.twilio.com/2010-04-01/Accounts/'.$account.'/Messages.json'=>\Illuminate\Support\Facades\Http::response(['sid'=>'SM'.str_repeat('2',32),'status'=>'queued']),
        ]);
        $this->assertFalse($contacts->consent($b,$first,'whatsapp',true));
        $this->assertTrue($contacts->start($b,$first,'session-a',$phone,$provider));
        $this->assertFalse($contacts->verify($b,$first,'session-b','123456',$provider));
        $this->assertFalse($contacts->verify($b,$second,'session-a','123456',$provider));
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $this->assertTrue($contacts->verify($b,$first,'session-a','123456',$provider));
        $this->assertNotSame($phone,DB::table('business_notification_phones')->where('business_user_id',$first->id)->value('encrypted_phone'));
        $this->assertTrue($contacts->consent($b,$first,'whatsapp',true));$this->assertTrue($contacts->consent($b,$first,'sms',true));
        $this->travel(2)->seconds();
        app(PurchaseOrderService::class)->createDraft($b,$maker,['request_key'=>(string)Str::uuid(),'intent'=>'submit','supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>10,'cost'=>70]]]);
        $notifications=app(NotificationService::class);$notifications->importPending();$notifications->importPending();
        $this->assertDatabaseCount('business_notification_deliveries',1);$this->assertDatabaseHas('business_notification_deliveries',['channel'=>'whatsapp','business_user_id'=>$first->id]);
        $delivery=DB::table('business_notification_deliveries')->where('channel','whatsapp')->first();$notice=$notifications->visible($b,$first)->firstOrFail();
        \Illuminate\Support\Facades\Http::assertSentCount(2); // no provider call during import
        $this->assertSame('skipped',app(NotificationChannels::class)->send($delivery,$b,$second,$notice));
        $this->assertSame('accepted',app(NotificationChannels::class)->send($delivery,$b,$first,$notice));
        \Illuminate\Support\Facades\Http::assertSent(fn($request)=>str_ends_with($request->url(),'/Messages.json')&&$request['To']==='whatsapp:'.$phone&&$request['ContentSid']==='HX'.str_repeat('1',32)&&!isset($request['Body']));
        $this->assertTrue($contacts->consent($b,$first,'whatsapp',false));$this->assertTrue($contacts->consent($b,$first,'whatsapp',true));
        $this->assertSame('skipped',app(NotificationChannels::class)->send($delivery,$b,$first,$notice));
        $contacts->forget($b,$first);$this->assertFalse($contacts->state($b,$first,'session-a')['verified']);
        \Illuminate\Support\Facades\Http::assertSentCount(3);$this->noPosting();$this->travelBack();
    }
    public function test_phone_budget_is_persistent_and_bounded(): void
    {
        config(['business_notifications.phone.daily_verification_limit'=>3]);
        $budget=\App\Services\Public\Business\Admin\Settings\Notifications\PhoneNotificationBudget::class;
        for($i=0;$i<3;$i++)$this->assertTrue($budget::reserve('verify',1,1,'+8801700000000'));
        $this->assertFalse($budget::reserve('verify',1,1,'+8801700000000'));
        $this->assertFalse($budget::reserve('verify',2,2,'+8801800000000'));
    }
    public function test_phase6_daily_summary_is_tenant_scoped_and_deduplicated(): void
    {
        [$b,$maker,$first,$second]=$this->submit();$service=app(NotificationService::class);$service->importPending();
        $this->travel(1)->days();
        DB::table('business_notification_automation')->insert(['business_id'=>$b->id,'daily'=>true,'timezone'=>'Asia/Dhaka','run_time'=>'00:00','revision'=>(string)Str::uuid(),'updated_by'=>$maker->id,'created_at'=>now()->subDays(2),'updated_at'=>now()->subDays(2)]);
        $automation=app(\App\Services\Public\Business\Admin\Settings\Notifications\NotificationAutomation::class);
        $automation->run($service);$automation->run($service);
        $summary=$service->visible($b,$first)->where('category','automation')->firstOrFail();
        $this->assertSame('automation.daily-summary',$summary->data['event']);$this->assertSame(1,$service->visible($b,$first)->where('category','automation')->count());
        $this->assertSame(0,$service->visible($b,$second)->where('category','automation')->count());$this->assertStringContainsString('1 notifications',$summary->data['message']);
        $this->assertFalse(in_array('sms',\App\Services\Public\Business\Admin\Settings\Notifications\NotificationPolicy::allowedChannels('automation.daily-summary'),true));$this->noPosting();
    }
    public function test_phase6_pending_reminder_rechecks_assignee_and_age(): void
    {
        [$b,$maker,$first,$second]=$this->submit();$service=app(NotificationService::class);$service->importPending();
        $this->travel(2)->days();
        DB::table('business_notification_automation')->insert(['business_id'=>$b->id,'reminder'=>true,'timezone'=>'Asia/Dhaka','run_time'=>'00:00','min_age_hours'=>24,'revision'=>(string)Str::uuid(),'updated_by'=>$maker->id,'created_at'=>now()->subDays(3),'updated_at'=>now()->subDays(3)]);
        $automation=app(\App\Services\Public\Business\Admin\Settings\Notifications\NotificationAutomation::class);$automation->run($service);$automation->run($service);
        $notice=$service->visible($b,$first)->where('category','automation')->firstOrFail();$this->assertSame('automation.approval-reminder',$notice->data['event']);$this->assertTrue($automation->current($service,$b,$first,$notice));
        $this->assertSame(0,$service->visible($b,$second)->where('category','automation')->count());$first->accesses()->update(['can_view'=>false]);
        $this->assertFalse($automation->current($service,$b,$first->fresh(),$notice));$this->noPosting();
    }
    public function test_phase6_provider_poll_and_retention_keep_delivery_identity(): void
    {
        [$b,$maker,$first]=$this->submit();$service=app(NotificationService::class);$service->importPending();$notice=$service->visible($b,$first)->firstOrFail();
        $sid='SM'.str_repeat('a',32);$account='AC'.str_repeat('b',32);
        config(['business_notifications.phone.status_monitor_enabled'=>true,'business_notifications.phone.account_sid'=>$account,'business_notifications.phone.api_key_sid'=>'SK'.str_repeat('c',32),'business_notifications.phone.api_key_secret'=>'test-only']);
        $job=['business_id'=>$b->id,'business_user_id'=>$first->id,'notification_id'=>$notice->id,'channel'=>'sms','target_id'=>999,'status'=>'accepted','available_at'=>now(),'accepted_at'=>now(),'provider_sid'=>$sid,'provider_status'=>'queued','provider_next_check_at'=>now()->subMinute(),'created_at'=>now(),'updated_at'=>now()];
        $id=DB::table('business_notification_deliveries')->insertGetId($job);
        \Illuminate\Support\Facades\Http::preventStrayRequests();\Illuminate\Support\Facades\Http::fake(['https://api.twilio.com/2010-04-01/Accounts/'.$account.'/Messages/'.$sid.'.json'=>\Illuminate\Support\Facades\Http::response(['sid'=>$sid,'account_sid'=>$account,'status'=>'undelivered','error_code'=>30003])]);
        $maintenance=app(\App\Services\Public\Business\Admin\Settings\Notifications\NotificationMaintenance::class);$provider=app(\App\Services\Public\Business\Admin\Settings\Notifications\TwilioNotificationProvider::class);
        $this->assertSame(['checked'=>1,'errors'=>0],$maintenance->poll($provider));$this->assertSame(['checked'=>0,'errors'=>0],$maintenance->poll($provider));
        \Illuminate\Support\Facades\Http::assertSentCount(1);$this->assertDatabaseHas('business_notification_deliveries',['id'=>$id,'status'=>'accepted','provider_status'=>'undelivered','provider_error_code'=>30003,'provider_next_check_at'=>null]);
        DB::table('business_notification_automation')->insert(['business_id'=>$b->id,'retention_days'=>30,'revision'=>(string)Str::uuid(),'updated_by'=>$maker->id,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('business_notification_deliveries')->where('id',$id)->update(['updated_at'=>now()->subDays(40),'claim_token'=>'old-token']);
        $this->assertSame(1,$maintenance->retire());$this->assertSame(0,$maintenance->retire());$this->assertDatabaseHas('business_notification_deliveries',['id'=>$id,'provider_sid'=>null,'claim_token'=>null,'provider_status'=>'undelivered']);$this->assertDatabaseHas('notifications',['id'=>$notice->id]);$this->noPosting();
    }
    public function test_revoked_role_hides_notices_and_fails_recipient_eligibility(): void
    {
        [$b,$maker,$first]=$this->submit();$service=app(NotificationService::class);$service->importPending();
        $this->assertGreaterThan(0,$service->visible($b,$first)->count());
        $first->role()->update(['is_active'=>false]);
        $this->assertSame(0,$service->visible($b,$first->fresh())->count());
        $this->assertFalse(NotificationService::eligibleUser($b,$first->fresh()));
    }
}
