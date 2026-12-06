<?php
namespace Tests\Feature\Authority;
use App\Models\{AuthorityUser,Business,BusinessCategory,BusinessRole,BusinessUser,User};
use App\Models\Authority\Admin\Authorization\Roles\AuthorityRole;
use App\Models\Authority\Admin\Authorization\AccessControl\AuthorityRoleAccess;
use App\Services\Authority\Admin\Authorization\AccessControl\AuthorityAccess;
use App\Services\Authority\Admin\PlatformSettings\Notifications\Announcements\AnnouncementService;
use App\Services\Authority\Admin\PlatformSettings\Notifications\ChannelAccess\AuthorityChannelPolicy;
use App\Services\Authority\Admin\PlatformSettings\Notifications\Inbox\PlatformNoticeService;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationService,NotificationPolicy};
use App\Services\BusinessSubscriptionService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
final class AuthorityNotificationTest extends TestCase
{
    use RefreshDatabase;
    private function business(string $name): array
    {
        $owner=User::create(['name'=>$name,'email'=>$name.'@example.test','approval_status'=>'Approved']);
        $b=Business::create(['name'=>$name,'domain'=>$name,'owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $role=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $user=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$owner->id,'role_id'=>$role->id,'name'=>$name,'email'=>$owner->email,'password'=>'test-password123','approval_status'=>'Approved']);
        return [$b,$user];
    }
    private function authority(bool $super=false): AuthorityUser
    {
        $email=(string)Str::uuid().'@example.test';$u=User::create(['name'=>'Platform staff','email'=>$email,'approval_status'=>'Approved']);$role=AuthorityRole::create(['name'=>$email,'approval_status'=>'Approved']);
        return AuthorityUser::create(['name'=>'Platform staff','email'=>$email,'password'=>'test-password123','user_id'=>$u->id,'role_id'=>$role->id,'approval_status'=>'Approved','is_super_admin'=>$super]);
    }
    public function test_navigation_requires_parent_child_and_action_grants(): void
    {
        $u=$this->authority();$service=app(AuthorityAccess::class);
        $module=DB::table('authority_modules')->where('slug','platform-settings')->first();$menu=DB::table('authority_menus')->where('module_id',$module->id)->where('slug','notifications')->first();$child=DB::table('authority_child_menus')->where('menu_id',$menu->id)->where('slug','announcements')->first();
        $this->assertFalse($service->can($u,'platform-settings','notifications','announcements'));
        foreach([['module',$module],['menu',$menu],['child',$child]] as [$type,$node])AuthorityRoleAccess::create(['role_id'=>$u->role_id,'scope_type'=>$type,'scope_id'=>$node->id,'can_view'=>true,'can_create'=>false,'approval_status'=>'Approved']);
        $this->assertTrue((new AuthorityAccess())->can($u,'platform-settings','notifications','announcements'));
        $this->assertFalse((new AuthorityAccess())->can($u,'platform-settings','notifications','announcements','create'));
        $this->assertTrue((new AuthorityAccess())->can($this->authority(true),'platform-settings','notifications','announcements','create'));
    }
    public function test_channel_restriction_blocks_legacy_and_current_channels_only_for_target_tenant(): void
    {
        $this->seed(ModuleMenuSeeder::class);[$a,$u]=$this->business('one');[$b,$v]=$this->business('two');$policy=app(NotificationPolicy::class);
        DB::table('authority_notification_channels')->insert(['business_id'=>$a->id,'channels'=>'[]','updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $this->assertFalse($policy->permits($a,$u,['event'=>'approval.assigned'],'pusher'));
        $this->assertFalse($policy->permits($a,$u,['event'=>'legacy'],'email'));
        $this->assertTrue($policy->permits($b,$v,['event'=>'legacy'],'email'));
        $this->assertTrue($policy->rule($a,'approval.assigned')['enabled']);
        $this->assertSame([],AuthorityChannelPolicy::normalize(['in_app','invalid',[]]));
    }
    public function test_selected_announcement_is_idempotent_and_owner_only(): void
    {
        $this->seed(ModuleMenuSeeder::class);[$a,$u]=$this->business('one');[$b,$v]=$this->business('two');
        $data=['scope'=>'selected','business_ids'=>[$a->id],'request_key'=>(string)Str::uuid(),'title'=>'Maintenance','title_bn'=>'রক্ষণাবেক্ষণ','message'=>'Maintenance notice','message_bn'=>'রক্ষণাবেক্ষণ নোটিশ','priority'=>1];
        $actor=$this->authority(true);$campaign=app(AnnouncementService::class);$id=$campaign->create($data,$actor->id);
        $this->assertSame($id,$campaign->create($data,$actor->id));$this->assertDatabaseCount('authority_notification_campaigns',1);$this->assertDatabaseCount('authority_notification_events',1);
        $service=app(NotificationService::class);$platform=app(PlatformNoticeService::class);$platform->publish($service);$platform->publish($service);
        $this->assertSame(1,$service->visible($a,$u)->where('category','platform')->count());$this->assertSame(0,$service->visible($b,$v)->where('category','platform')->count());
        $this->assertDatabaseHas('authority_notification_events',['campaign_id'=>$id,'owner_result'=>'published']);
        $u->role->update(['is_owner'=>false]);$this->assertSame(0,$service->visible($a,$u->fresh())->where('category','platform')->count());
    }
    public function test_expiry_event_is_deduplicated_and_expiry_after_extension_is_not_published(): void
    {
        $this->seed(ModuleMenuSeeder::class);[$b,$u]=$this->business('one');$sub=PlatformNoticeService::currentSubscription($b);$this->assertNotNull($sub);$sub->update(['ends_at'=>now()->addDays(3)]);
        $platform=app(PlatformNoticeService::class);$platform->scan();$platform->scan();
        $this->assertSame(1,DB::table('authority_notification_events')->where('business_id',$b->id)->where('kind','subscription.expiring')->count());
        $sub->update(['ends_at'=>now()->addDays(30)]);$platform->publish(app(NotificationService::class));
        $this->assertDatabaseHas('authority_notification_events',['business_id'=>$b->id,'kind'=>'subscription.expiring','owner_result'=>'skipped']);
    }
}
