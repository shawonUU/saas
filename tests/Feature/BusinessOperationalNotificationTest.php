<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,ChildMenu,User};
use App\Models\Configurations\{Product,Supplier,Variant};
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderService;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\{NotificationService,OperationalNotificationScanner};
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BusinessOperationalNotificationTest extends TestCase
{
    use RefreshDatabase;
    private function tenant(string $key='operation-notices'): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $account=User::create(['name'=>'Owner','email'=>$key.'@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$account->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>$key,'domain'=>$key,'approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $role=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $u=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$account->id,'role_id'=>$role->id,'name'=>'Owner','email'=>$account->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $person=User::create(['name'=>'Staff','email'=>$key.'-staff@test.local','approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Staff','is_owner'=>false,'approval_status'=>'Approved']);
        $staff=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$person->id,'role_id'=>$staffRole->id,'name'=>'Staff','email'=>$person->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $main=app(Inventory::class)->main($b);
        $supplier=Supplier::create(['business_id'=>$b->id,'name'=>'Supplier','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        return [$b,$u,$staff,$main,$supplier,$variant];
    }
    private function order(array $fixture,string $intent='submit')
    {
        [$b,$u,,$main,$supplier,$variant]=$fixture;
        return app(PurchaseOrderService::class)->createDraft($b,$u,['warehouse_id'=>$main->id,'request_key'=>(string)Str::uuid(),'intent'=>$intent,'supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>10,'cost'=>70]]]);
    }
    private function scan(): void
    {
        $s=app(OperationalNotificationScanner::class);$s->scan();$s->publishPending(app(NotificationService::class));
    }
    private function grantLowStock(BusinessUser $staff): void
    {
        $module=Module::where('slug','inventory')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','stock')->firstOrFail();$child=ChildMenu::where('menu_id',$menu->id)->where('slug','low-stock')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$staff->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$child->id,'can_view'=>true,'approval_status'=>'Approved']);
    }
    public function test_approved_po_announced_once_and_draft_not_announced(): void
    {
        $f=$this->tenant();[$b,$u,$staff]=$f;$this->order($f,'draft');$this->order($f);$this->scan();$this->scan();
        $this->assertSame(1,DB::table('business_notification_operations')->where('event_type','purchase.order.approved')->count());
        $service=app(NotificationService::class);$this->assertSame(1,$service->visible($b,$u)->where('category','operation')->count());$this->assertSame(0,$service->visible($b,$staff)->count());
        $this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);
    }
    public function test_phase5_selected_recipients_cannot_bypass_scope_and_disabled_events_are_consumed(): void
    {
        $f=$this->tenant();[$b,$owner,$staff]=$f;
        $key=['business_id'=>$b->id,'event_type'=>'purchase.order.approved'];
        DB::table('business_notification_rules')->insert($key+['enabled'=>true,'recipient_mode'=>'selected','recipient_user_ids'=>json_encode([$staff->id]),'channels'=>'[]','priority'=>1,'updated_by'=>$owner->id,'created_at'=>now(),'updated_at'=>now()]);
        $this->order($f);$this->scan();$this->assertSame(0,app(NotificationService::class)->visible($b,$staff)->count());$this->assertSame(0,app(NotificationService::class)->visible($b,$owner)->where('category','operation')->count());
        DB::table('business_notification_rules')->where($key)->update(['enabled'=>false,'recipient_mode'=>'default']);
        $this->order($f);$this->scan();$this->assertSame(2,DB::table('business_notification_operations')->where('business_id',$b->id)->where('event_type','purchase.order.approved')->whereNotNull('processed_at')->count());
        DB::table('business_notification_rules')->where($key)->delete();$this->scan();$this->assertSame(0,app(NotificationService::class)->visible($b,$owner)->where('category','operation')->count());
        $this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);
    }
    public function test_old_posting_is_not_replayed_and_late_approval_of_old_draft_is_detected(): void
    {
        $f=$this->tenant();$old=$this->order($f);DB::table('purchase_orders')->where('id',$old->id)->update(['approved_at'=>now()->subDays(2)]);
        $draft=$this->order($f,'draft');DB::table('purchase_orders')->where('id',$draft->id)->update(['created_at'=>now()->subDays(2)]);
        $this->scan();$this->assertDatabaseCount('business_notification_operations',0);
        [$b,$u]=$f;DB::transaction(fn()=>app(\App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine::class)->submit($b,$u,\App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry::PO,$draft->id,'create'));
        $this->scan();$this->assertDatabaseHas('business_notification_operations',['event_type'=>'purchase.order.approved','source_id'=>$draft->id]);
    }
    public function test_rolled_back_purchase_creates_no_operational_event(): void
    {
        $f=$this->tenant();try{DB::transaction(function()use($f){$this->order($f);throw new \RuntimeException('rollback');});}catch(\RuntimeException $e){$this->assertSame('rollback',$e->getMessage());}
        $this->scan();$this->assertDatabaseCount('business_notification_operations',0);
    }
    public function test_low_stock_uses_warehouse_and_visibility_is_rechecked_after_revocation(): void
    {
        [$b,$owner,$staff,$main,,$variant]=$this->tenant();$this->grantLowStock($staff);
        DB::transaction(fn()=>app(Inventory::class)->move($b,$variant,4,'opening',70,'opening',$variant->id,'',(int)$main->id));
        $this->scan();$this->scan();$service=app(NotificationService::class);
        $this->assertSame(1,DB::table('business_notification_operations')->where('event_type','inventory.low-stock')->count());
        $this->assertSame(1,$service->visible($b,$staff)->where('category','alert')->count());
        $staff->accesses()->update(['can_view'=>false]);$this->assertSame(0,$service->visible($b,$staff)->count());
    }
    public function test_transfer_requires_access_to_both_branches_and_tenant_match(): void
    {
        [$b,$owner,$staff,$main]=$this->tenant();
        $module=Module::where('slug','inventory')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','movements')->firstOrFail();$child=ChildMenu::where('menu_id',$menu->id)->where('slug','stock-transfer')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$staff->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$child->id,'can_view'=>true,'approval_status'=>'Approved']);
        $master=app(\App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService::class);$request=$master->submit($b,$owner,'branch','create',['code'=>'OUTLET','name'=>'Outlet','name_bn'=>'আউটলেট','is_active'=>true]);
        $this->assertSame('Approved',$request->approval_status);
        $event=DB::table('business_notification_operations')->insertGetId(['business_id'=>$b->id,'event_type'=>'inventory.transfer.posted','source_id'=>9001,'occurrence'=>'once','branch_id'=>$main->branch_id,'other_branch_id'=>$request->record_id,'source_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $registry=app(\App\Services\Public\Business\Admin\Settings\Business\Notifications\OperationalEventRegistry::class);
        $this->assertFalse($registry->visibleEvents($b,$staff)->where('id',$event)->exists());
        // Owner is authorized for both locations; staff needs both actual memberships.
        $this->assertTrue($registry->visibleEvents($b,$owner)->where('id',$event)->exists());
        DB::table('business_user_branches')->insert(['business_id'=>$b->id,'business_user_id'=>$staff->id,'branch_id'=>$request->record_id,'created_at'=>now(),'updated_at'=>now()]);
        $this->assertTrue($registry->visibleEvents($b,$staff)->where('id',$event)->exists());
        $service=app(NotificationService::class);$service->publishOperation($event);$this->assertSame(1,$service->visible($b,$staff)->count());
        DB::table('business_user_branches')->where('business_id',$b->id)->where('business_user_id',$staff->id)->where('branch_id',$request->record_id)->delete();
        $this->assertSame(0,$service->visible($b,$staff)->count());
    }
    public function test_day_reminder_is_once_per_open_date_and_does_not_close_it(): void
    {
        [$b,$owner,,$main]=$this->tenant();$open=now('Asia/Dhaka')->subDays(2)->toDateString();
        DB::table('branch_day_settings')->insert(['business_id'=>$b->id,'branch_id'=>$main->branch_id,'manual_mode'=>true,'open_date'=>$open,'timezone'=>'Asia/Dhaka','alert_start_time'=>'02:00:00','closing_deadline'=>'04:00:00','created_at'=>now(),'updated_at'=>now()]);
        $this->scan();$this->scan();$this->assertSame(1,DB::table('business_notification_operations')->where('event_type','settings.branch-day.overdue')->count());
        $this->assertSame($open,DB::table('branch_day_settings')->where('business_id',$b->id)->value('open_date'));$this->assertDatabaseCount('branch_day_closures',0);
    }
}
