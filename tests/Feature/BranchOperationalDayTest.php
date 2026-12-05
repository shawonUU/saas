<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Variant,Warehouse};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions};
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,BranchMembershipService};
use App\Services\Public\Business\Admin\Finance\Expenses\NewExpense\ExpenseService;
use App\Services\Public\Business\Admin\Inventory\Movements\{Inventory,StockTransfer\StockTransferService};
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\{BranchDayService,BusinessDateService};
use Carbon\CarbonImmutable;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchOperationalDayTest extends TestCase
{
    use RefreshDatabase;
    protected function tearDown(): void {CarbonImmutable::setTestNow();parent::tearDown();}
    private function at(string $time): void {CarbonImmutable::setTestNow(CarbonImmutable::parse($time,'Asia/Dhaka'));}
    private function fixture(): array
    {
        $this->at('2026-12-01 12:00:00');$this->seed(ModuleMenuSeeder::class);
        $u=User::create(['name'=>'Owner','email'=>'branch-day-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$u->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Day Test','domain'=>'daytest','approval_status'=>'Approved']);app(BusinessSubscriptionService::class)->activateBasic($b);
        $role=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $owner=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$role->id,'name'=>'Owner','email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $sr=BusinessRole::create(['business_id'=>$b->id,'name'=>'Staff','is_owner'=>false,'approval_status'=>'Approved']);$s=User::create(['name'=>'Reviewer','email'=>'branch-day-review@test.local','approval_status'=>'Approved']);
        $staff=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$s->id,'role_id'=>$sr->id,'name'=>$s->name,'email'=>$s->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $module=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','pending-approvals')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$staff->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        $access=app(BranchAccess::class);$main=app(Inventory::class)->main($b);$primary=$access->ensureDefault($b);
        $master=app(MasterDataApprovalService::class);$request=$master->submit($b,$owner,'branch','create',['code'=>'OUTLET','name'=>'Outlet','name_bn'=>'আউটলেট','is_active'=>true]);$outlet=$access->active($b)->findOrFail($request->record_id);
        $request=$master->submit($b,$owner,'warehouse','create',['code'=>'OUTLET-WH','name'=>'Outlet warehouse','branch_id'=>$outlet->id,'is_active'=>true]);$wh=Warehouse::findOrFail($request->record_id);
        return [$b,$owner,$staff,$primary,$outlet,$main,$wh];
    }
    private function configure($b,$owner,$branch,bool $enabled=true): void
    {
        $s=app(BranchDayService::class);$s->configure($b,$owner,(int)$branch->id,['manual_mode'=>$enabled,'alert_start_time'=>'02:00','closing_deadline'=>'04:00','version'=>$s->version($b,(int)$branch->id)]);
    }
    private function close($b,$owner,$branch): void
    {
        $s=app(BranchDayService::class);$s->close($b,$owner,(int)$branch->id,$s->setting($b,(int)$branch->id)->open_date->toDateString(),$s->version($b,(int)$branch->id));
    }
    private function expense($b,$owner,$branch): object
    {
        request()->attributes->set('current_branch',$branch);return app(ExpenseService::class)->submit($b,$owner,['request_key'=>(string)Str::uuid(),'description'=>'Branch supplies','amount'=>50,'method'=>'cash','expense_date'=>'2026-12-01']);
    }
    public function test_default_inherited_mode_and_optional_branch_settings(): void
    {
        [$b,$owner,,$main,$outlet]=$this->fixture();$s=app(BranchDayService::class);
        $this->assertNull($s->status($b,(int)$main->id));$this->assertNull($s->status($b,(int)$outlet->id));
        $this->configure($b,$owner,$outlet);$this->assertSame('2026-12-01',$s->status($b,(int)$outlet->id)['business_date']);$this->assertNull($s->status($b,(int)$main->id));
        $this->assertDatabaseCount('branch_day_settings',1);$this->assertDatabaseCount('branch_day_closures',0);
    }
    public function test_one_branch_closes_without_advancing_another_and_stale_close_is_rejected(): void
    {
        [$b,$owner,,$main,$outlet]=$this->fixture();$this->configure($b,$owner,$main);$this->configure($b,$owner,$outlet);$s=app(BranchDayService::class);$this->at('2026-12-02 05:00:00');$old=$s->version($b,(int)$outlet->id);
        $global=app(BusinessDateService::class)->current($b)->open_date->toDateString();$this->close($b,$owner,$outlet);
        $this->assertSame('2026-12-02',$s->status($b,(int)$outlet->id)['business_date']);$this->assertTrue($s->status($b,(int)$main->id)['overdue']);$this->assertSame($global,app(BusinessDateService::class)->current($b)->open_date->toDateString());
        try{$s->close($b,$owner,(int)$outlet->id,'2026-12-01',$old);$this->fail('Stale close accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('branch_day',$e->errors());}$this->assertDatabaseCount('branch_day_closures',1);
    }
    public function test_overdue_branch_posting_is_atomic_and_other_branch_still_posts(): void
    {
        [$b,$owner,,$main,$outlet]=$this->fixture();$this->configure($b,$owner,$outlet);$this->at('2026-12-02 05:00:00');
        try{$this->expense($b,$owner,$outlet);$this->fail('Overdue branch posted.');}catch(ValidationException $e){$this->assertArrayHasKey('branch_day',$e->errors());}
        $this->assertDatabaseCount('expenses',0);$this->assertDatabaseCount('journals',0);$doc=$this->expense($b,$owner,$main);$this->assertSame('posted',$doc->posting_status);
        $this->close($b,$owner,$outlet);$doc=$this->expense($b,$owner,$outlet);$this->assertSame('posted',$doc->posting_status);
        $this->assertDatabaseHas('journals',['business_id'=>$b->id,'source_type'=>'expense','source_id'=>$doc->id,'branch_id'=>$outlet->id,'branch_business_date'=>'2026-12-02']);
    }
    public function test_delayed_final_approval_uses_original_branch_current_open_day(): void
    {
        [$b,$owner,$staff,$main,$outlet]=$this->fixture();$this->configure($b,$owner,$outlet);
        app(BranchMembershipService::class)->submit($b,$owner,$staff->id,[(int)$main->id,(int)$outlet->id],false);
        $scope=app(Actions::class)->scope(Actions::EXPENSE);$workflow=ApprovalWorkflow::create($scope+['business_id'=>$b->id,'scope_key'=>'action:'.Str::uuid(),'action_key'=>Actions::EXPENSE,'conditions'=>'[]','priority'=>100,'name'=>'Expense approval','is_enabled'=>true]);$workflow->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$staff->id]);
        $doc=$this->expense($b,$owner,$outlet);$entry=ApprovalRequest::where('business_id',$b->id)->where('subject_table','expenses')->where('subject_id',(string)$doc->id)->firstOrFail();
        $this->at('2026-12-02 05:00:00');request()->attributes->set('current_branch',$main);
        try{app(ApprovalEngine::class)->decide($b,$staff,$entry->id,'Approved',null,1);$this->fail('Overdue source accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('branch_day',$e->errors());}
        $this->assertSame('Pending',$entry->fresh()->approval_status);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('approval_decisions',0);
        $this->close($b,$owner,$outlet);app(ApprovalEngine::class)->decide($b,$staff,$entry->id,'Approved',null,1);
        $this->assertSame('Approved',$entry->fresh()->approval_status);$this->assertSame('2026-12-02',json_decode($entry->fresh()->execution_branch_dates,true)[$outlet->id]);$this->assertDatabaseHas('journals',['source_type'=>'expense','source_id'=>$doc->id,'branch_id'=>$outlet->id,'branch_business_date'=>'2026-12-02']);
    }
    public function test_cross_branch_transfer_checks_both_days_before_movement(): void
    {
        [$b,$owner,,$main,$outlet,$mainWh,$outWh]=$this->fixture();$this->configure($b,$owner,$outlet);
        $p=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'BD-RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);$v=Variant::create(['business_id'=>$b->id,'product_id'=>$p->id,'sku'=>'BD-RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        DB::transaction(fn()=>app(Inventory::class)->move($b,$v,10,'opening',70,'opening',$v->id));$this->at('2026-12-02 05:00:00');request()->attributes->set('current_branch',$main);
        $data=['request_key'=>(string)Str::uuid(),'from_warehouse_id'=>$mainWh->id,'to_warehouse_id'=>$outWh->id,'variant_id'=>$v->id,'quantity'=>3];
        try{app(StockTransferService::class)->submit($b,$owner,$data);$this->fail('Overdue destination accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('branch_day',$e->errors());}
        $this->assertDatabaseCount('stock_movements',1);$this->assertEquals(10,$v->fresh()->stock);$this->close($b,$owner,$outlet);app(StockTransferService::class)->submit($b,$owner,$data);
        $this->assertDatabaseHas('stock_movements',['warehouse_id'=>$outWh->id,'branch_id'=>$outlet->id,'branch_business_date'=>'2026-12-02','quantity'=>3]);$this->assertEquals(10,$v->fresh()->stock);
    }
    public function test_unauthorized_user_cannot_change_branch_policy(): void
    {
        [$b,,$staff,,$outlet]=$this->fixture();$this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);$this->configure($b,$staff,$outlet);
    }
}
