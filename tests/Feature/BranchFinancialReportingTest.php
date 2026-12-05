<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,ChildMenu,Menu,Module,User};
use App\Models\Accounts\{Account,Journal,JournalLine};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Configurations\Branch\Branch;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions,ApprovalPolicyResolver};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Finance\{CentralFinanceLocation,FinanceReportScope};
use App\Services\Public\Business\Admin\Finance\Banking\BankTransfers\BankTransferService;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\{Accounting,ManualJournalService};
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BranchFinancialReportingTest extends TestCase
{
    use RefreshDatabase;
    private function tenant(string $domain): array
    {
        $global=User::create(['name'=>'Owner','email'=>$domain.'@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$global->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>$domain,'domain'=>$domain,'approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $owner=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$global->id,'role_id'=>$ownerRole->id,'name'=>'Owner','email'=>$global->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $main=app(BranchAccess::class)->ensureDefault($b);
        $outlet=Branch::create(['business_id'=>$b->id,'code'=>'OUTLET','name'=>'Outlet','approval_status'=>'Approved','is_active'=>true]);
        app(Accounting::class)->ensure($b);
        return [$b,$owner,$main,$outlet];
    }
    private function staff(Business $b,bool $global=false): BusinessUser
    {
        $u=User::create(['name'=>'Finance reviewer','email'=>Str::uuid().'@test.local','approval_status'=>'Approved']);
        $role=BusinessRole::create(['business_id'=>$b->id,'name'=>'Finance reviewer '.Str::random(5),'is_owner'=>false,'approval_status'=>'Approved']);
        $staff=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$role->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved','all_branches'=>$global]);
        if($global)$staff->update(['all_branches'=>true]);
        return $staff->fresh();
    }
    private function entry(Business $b,?Branch $branch,float $amount,string $date): Journal
    {
        $journal=Journal::create(['business_id'=>$b->id,'branch_id'=>$branch?->id,'source_type'=>'test_report','source_id'=>Journal::where('business_id',$b->id)->count()+1,'memo'=>'Fixture','posted_at'=>$date.' 12:00:00']);
        foreach(['1000'=>[$amount,0],'4000'=>[0,$amount]] as $code=>[$d,$c])JournalLine::create(['business_id'=>$b->id,'journal_id'=>$journal->id,'account_id'=>Account::where('business_id',$b->id)->where('code',(string)$code)->value('id'),'debit'=>$d,'credit'=>$c]);
        return $journal;
    }
    private function requestFor(?string $branch=null): Request
    {
        return Request::create('/reports','GET',$branch===null?[]:['branch_filter'=>$branch]);
    }
    private function denied(callable $fn): void
    {
        try{$fn();$this->fail('Unauthorized report scope or central finance operation was accepted.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }
    public function test_selected_branch_consolidated_and_unallocated_totals_reconcile(): void
    {
        $this->seed(ModuleMenuSeeder::class);[$b,$owner,$main,$outlet]=$this->tenant('fin-report');
        $this->entry($b,$main,100,'2026-01-01');$this->entry($b,$outlet,200,'2026-01-02');$this->entry($b,null,50,'2026-01-01');
        [$foreign,,$foreignBranch]=$this->tenant('fin-foreign');$this->entry($foreign,$foreignBranch,900,'2026-01-01');
        request()->attributes->set('current_branch',$outlet);$svc=app(FinanceReportScope::class);
        $branch=$svc->resolve($this->requestFor(),$b,$owner);$this->assertEquals((string)$outlet->id,$branch['filter']);
        foreach([[(string)$main->id,100],[(string)$outlet->id,200],['unallocated',50],['all',350]] as [$filter,$amount]){
            $s=$svc->resolve($this->requestFor($filter),$b,$owner);$a=$svc->balances($b,$s);
            $this->assertEquals($amount,$a->firstWhere('code','4000')->credit);$this->assertEquals($amount,$a->sum('debit'));$this->assertEquals($a->sum('debit'),$a->sum('credit'));
        }
        $s=$svc->resolve($this->requestFor('all'),$b,$owner);$this->assertEquals(150,$svc->balances($b,$s,['to'=>'2026-01-01'])->sum('debit'));
        $this->denied(fn()=>$svc->resolve($this->requestFor((string)$foreignBranch->id),$b,$owner));
    }
    public function test_restricted_staff_cannot_select_unassigned_or_consolidated_reports(): void
    {
        $this->seed(ModuleMenuSeeder::class);[$b,,$main,$outlet]=$this->tenant('fin-restricted');$staff=$this->staff($b);
        $this->entry($b,$main,100,'2026-01-01');$this->entry($b,$outlet,200,'2026-01-01');$this->entry($b,null,50,'2026-01-01');
        request()->attributes->set('current_branch',$main);$svc=app(FinanceReportScope::class);
        $scope=$svc->resolve($this->requestFor(),$b,$staff);$this->assertEquals(100,$svc->balances($b,$scope)->sum('debit'));
        foreach(['all','unallocated',(string)$outlet->id] as $bad)$this->denied(fn()=>$svc->resolve($this->requestFor($bad),$b,$staff));
        $this->denied(fn()=>$svc->resolve($this->requestFor(),$b,$staff,true));
        $this->denied(fn()=>app(CentralFinanceLocation::class)->identity($b,$staff,['finance_scope'=>'selected']));
    }
    public function test_single_branch_keeps_legacy_unallocated_entries_in_default_report(): void
    {
        $this->seed(ModuleMenuSeeder::class);[$b,$owner,$main,$outlet]=$this->tenant('fin-single');
        // Remove the unused test outlet to simulate an original single-branch business.
        DB::table('branches')->where('id',$outlet->id)->delete();
        $this->entry($b,null,55,'2026-01-01');$this->entry($b,$main,45,'2026-01-01');
        request()->attributes->set('current_branch',$main);$svc=app(FinanceReportScope::class);$scope=$svc->resolve($this->requestFor(),$b,$owner);
        $this->assertSame('all',$scope['filter']);$this->assertEquals(100,$svc->balances($b,$scope)->sum('debit'));
    }
    public function test_manual_voucher_keeps_selected_location_through_final_approval(): void
    {
        $this->seed(ModuleMenuSeeder::class);[$b,$owner,$main,$outlet]=$this->tenant('fin-voucher');$reviewer=$this->staff($b,true);
        $ap=Module::where('slug','approval')->firstOrFail();$apMenu=Menu::where('module_id',$ap->id)->where('slug','pending-approvals')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$reviewer->id,'module_id'=>$ap->id,'menu_id'=>$apMenu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved','is_active'=>true]);
        $finance=Module::where('slug','finance')->firstOrFail();$ledger=Menu::where('module_id',$finance->id)->where('slug','ledger')->firstOrFail();$child=ChildMenu::where('menu_id',$ledger->id)->where('slug','journal-entries')->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$finance->id,'menu_id'=>$ledger->id,'child_menu_id'=>$child->id,'scope_key'=>'child:'.$child->id,'name'=>'Voucher approval','is_enabled'=>true]);
        $workflow->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
        request()->attributes->set('current_branch',$outlet);
        $accounts=Account::where('business_id',$b->id)->pluck('id','code');
        $doc=app(ManualJournalService::class)->submit($b,$owner,['request_key'=>(string)Str::uuid(),'finance_scope'=>'selected','voucher_type'=>'JV','description'=>'Outlet allocation','lines'=>[['account_id'=>$accounts['6000'],'debit'=>150,'credit'=>0],['account_id'=>$accounts['1000'],'debit'=>0,'credit'=>150]]]);
        $this->assertSame('Pending',$doc->approval_status);$this->assertEquals($outlet->id,$doc->branch_id);$this->assertDatabaseCount('journals',0);
        $queue=ApprovalRequest::where('business_id',$b->id)->where('action_key',Actions::MANUAL_JOURNAL)->firstOrFail();
        request()->attributes->set('current_branch',$main);app(ApprovalEngine::class)->decide($b,$reviewer,$queue->id,'Approved',null,1);
        $this->assertSame('posted',$doc->fresh()->posting_status);$this->assertDatabaseHas('journals',['business_id'=>$b->id,'source_type'=>'manual','source_id'=>$doc->id,'branch_id'=>$outlet->id]);
    }
    public function test_shared_transfer_stays_unallocated_and_branch_rules_are_not_inferred(): void
    {
        $this->seed(ModuleMenuSeeder::class);[$b,$owner,,$outlet]=$this->tenant('fin-transfer');request()->attributes->set('current_branch',$outlet);
        $service=app(BankTransferService::class);
        $data=['request_key'=>(string)Str::uuid(),'direction'=>'cash_to_bank','amount'=>300,'reference_no'=>'CENTRAL','finance_scope'=>'central'];
        $doc=$service->submit($b,$owner,$data);$this->assertSame('posted',$doc->posting_status);$this->assertNull($doc->branch_id);
        $this->assertDatabaseHas('journals',['business_id'=>$b->id,'source_type'=>'cash_transfer','source_id'=>$doc->id,'branch_id'=>null]);
        $policy=app(ApprovalPolicyResolver::class);$rules=$policy->normalize($b,Actions::BANK_TRANSFER,['branch_id'=>(string)$outlet->id]);
        $this->assertFalse($policy->matches(Actions::BANK_TRANSFER,$rules,$service->snapshot($b,$doc->id)));
        $data['request_key']=(string)Str::uuid();$data['reference_no']='OUTLET';$data['finance_scope']='selected';$located=$service->submit($b,$owner,$data);
        $this->assertTrue($policy->matches(Actions::BANK_TRANSFER,$rules,$service->snapshot($b,$located->id)));
        $this->assertDatabaseHas('journals',['business_id'=>$b->id,'source_type'=>'cash_transfer','source_id'=>$located->id,'branch_id'=>$outlet->id]);
    }
}
