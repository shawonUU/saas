<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,ChildMenu,Menu,Module,User};
use App\Models\Accounts\Account;
use App\Models\Configurations\{Product,Supplier,Variant};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use App\Services\Public\Business\Admin\Finance\Expenses\NewExpense\ExpenseService;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\{Accounting,ManualJournalService};
use App\Services\Public\Business\Admin\Finance\Banking\BankTransfers\BankTransferService;
use App\Services\Public\Business\Admin\Finance\Payables\VendorPayments\VendorPaymentService;
use App\Services\Public\Business\Admin\Finance\Receivables\Collections\CustomerCollectionService;
use App\Services\Public\Business\Admin\Finance\Payments;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use App\Services\Public\Business\Admin\Sales\Orders\Sales;
use App\Services\Public\Business\Admin\Settings\Business\BusinessDate\BusinessDateService;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DocumentFinanceApprovalTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'fin-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Finance shop','domain'=>'fin-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $maker=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$owner->id,'role_id'=>$ownerRole->id,'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approval=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        $approvers=[];
        foreach([1,2] as $n){
            $u=User::create(['name'=>'Reviewer '.$n,'email'=>'fin-review-'.$n.'@test.local','approval_status'=>'Approved']);
            $person=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$staffRole->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
            BusinessUserAccess::create(['business_user_id'=>$person->id,'module_id'=>$approval->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
            $approvers[]=$person;
        }
        $supplier=Supplier::create(['business_id'=>$b->id,'name'=>'Supplier','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true,'approval_status'=>'Approved']);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true,'approval_status'=>'Approved']);
        return [$b,$maker,$approvers[0],$approvers[1],$supplier,$variant];
    }
    private function workflow(Business $b,string $menuSlug,string $childSlug,array $people): ApprovalWorkflow
    {
        $module=Module::where('slug','finance')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug',$menuSlug)->firstOrFail();
        $child=ChildMenu::where('menu_id',$menu->id)->where('slug',$childSlug)->firstOrFail();
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$child->id,'scope_key'=>'child:'.$child->id,'name'=>$childSlug,'is_enabled'=>true]);
        foreach($people as $i=>$person) $workflow->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
        return $workflow;
    }
    private function queue($document): ApprovalRequest { return ApprovalRequest::where('business_id',$document->business_id)->where('subject_table',$document->getTable())->where('subject_id',(string)$document->id)->firstOrFail(); }
    private function key(): string { return (string)Str::uuid(); }
    private function rejected(callable $fn,string $field): void
    {
        try { $fn();$this->fail('Expected validation failure: '.$field); }
        catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}
    }
    private function approve($b,$actor,$document,int $step=1): void { app(ApprovalEngine::class)->decide($b,$actor,$this->queue($document)->id,'Approved',null,$step); }
    private function balanced(Business $b,string $type,int $id,float $amount): void
    {
        $journal=DB::table('journals')->where('business_id',$b->id)->where('source_type',$type)->where('source_id',$id)->first();$this->assertNotNull($journal);
        $this->assertEquals($amount,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('debit'));
        $this->assertEquals($amount,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('credit'));
    }
    private function receipt($b,$maker,$supplier,$variant)
    {
        return app(Purchases::class)->create($b,['request_key'=>$this->key(),'supplier_id'=>$supplier->id,'items'=>[['variant_id'=>$variant->id,'quantity'=>10,'cost'=>70]]],$maker);
    }
    public function test_expense_is_saved_before_review_and_posts_only_after_final_step(): void
    {
        [$b,$maker,$first,$second]=$this->fixture();$workflow=$this->workflow($b,'expenses','new-expense',[$first,$second]);
        $service=app(ExpenseService::class);$data=['request_key'=>$this->key(),'description'=>'Office supplies','amount'=>100,'method'=>'cash','expense_date'=>today()->toDateString()];
        $doc=$service->submit($b,$maker,$data);$q=$this->queue($doc);
        $this->assertEquals($workflow->id,$q->workflow_id);$this->assertSame('Pending',$doc->approval_status);$this->assertSame('not_posted',$doc->posting_status);
        $this->assertDatabaseCount('expenses',1);$this->assertDatabaseCount('journals',0);$this->assertSame($doc->id,$service->submit($b,$maker,$data)->id);
        $this->rejected(fn()=>$service->submit($b,$maker,array_replace($data,['amount'=>200])),'request_key');
        $this->rejected(fn()=>app(Accounting::class)->post($b,'expense',$doc->id,'Bypass',['6000'=>[100,0],'1000'=>[0,100]]),'approval');
        try{$this->approve($b,$second,$doc);$this->fail('Out-of-order decision accepted');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->approve($b,$first,$doc);$this->assertDatabaseCount('journals',0);
        $this->approve($b,$second,$doc,2);$this->assertSame('posted',$doc->fresh()->posting_status);$this->balanced($b,'expense',$doc->id,100);
        $this->rejected(fn()=>$this->approve($b,$second,$doc,2),'approval');$this->assertDatabaseCount('journals',1);
    }
    public function test_manual_voucher_validates_before_submission_and_posts_saved_lines(): void
    {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'ledger','journal-entries',[$first]);app(Accounting::class)->ensure($b);
        $debit=Account::where('business_id',$b->id)->where('code','6000')->firstOrFail();$credit=Account::where('business_id',$b->id)->where('code','1000')->firstOrFail();
        $service=app(ManualJournalService::class);$data=['request_key'=>$this->key(),'voucher_type'=>'PV','description'=>'Approved cost','lines'=>[['account_id'=>$debit->id,'debit'=>200,'credit'=>0],['account_id'=>$credit->id,'debit'=>0,'credit'=>199]]];
        $this->rejected(fn()=>$service->submit($b,$maker,$data),'lines');$this->assertDatabaseCount('manual_journals',0);$this->assertDatabaseCount('approval_requests',0);
        $data['lines'][1]['credit']=200;$doc=$service->submit($b,$maker,$data);$this->assertNull($doc->journal_id);$this->assertCount(2,json_decode($doc->draft_lines,true));$this->assertDatabaseCount('journals',0);
        $this->approve($b,$first,$doc);$this->assertNotNull($doc->fresh()->journal_id);$this->balanced($b,'manual',$doc->id,200);
    }
    public function test_transfer_auto_posts_without_workflow_and_rejected_transfer_has_no_effect(): void
    {
        [$b,$maker,$first]=$this->fixture();$service=app(BankTransferService::class);$data=['request_key'=>$this->key(),'direction'=>'cash_to_bank','amount'=>300,'reference_no'=>'REF-001'];
        $auto=$service->submit($b,$maker,$data);$this->assertSame('posted',$auto->posting_status);$this->balanced($b,'cash_transfer',$auto->id,300);$this->assertDatabaseCount('approval_requests',0);
        $this->workflow($b,'banking','bank-transfers',[$first]);$pending=$service->submit($b,$maker,array_replace($data,['request_key'=>$this->key(),'reference_no'=>'REF-002']));
        app(ApprovalEngine::class)->decide($b,$first,$this->queue($pending)->id,'Rejected','Wrong reference',1);
        $this->assertSame('Rejected',$pending->fresh()->approval_status);$this->assertSame('not_posted',$pending->fresh()->posting_status);$this->assertDatabaseCount('journals',1);
    }
    public function test_vendor_payment_instruction_does_not_change_due_until_approved(): void
    {
        [$b,$maker,$first,,$supplier,$variant]=$this->fixture();$receipt=$this->receipt($b,$maker,$supplier,$variant);$this->workflow($b,'payables','vendor-payments',[$first]);
        $service=app(VendorPaymentService::class);$doc=$service->submit($b,$maker,['request_key'=>$this->key(),'document_id'=>$receipt->id,'amount'=>250,'method'=>'bank','reference_no'=>'V-001']);
        $this->assertDatabaseCount('finance_payment_requests',1);$this->assertDatabaseCount('payments',0);$this->assertEquals(0,$receipt->fresh()->paid);$this->assertDatabaseCount('journals',1);
        $this->rejected(fn()=>app(Payments::class)->payPurchase($b,$receipt,250,'bank','V-001',$doc->payment_key),'approval');$this->assertDatabaseCount('payments',0);$this->assertEquals(0,$receipt->fresh()->paid);
        $this->approve($b,$first,$doc);$this->assertEquals(250,$receipt->fresh()->paid);$this->assertDatabaseCount('payments',1);$this->balanced($b,'payment',$doc->fresh()->posted_payment_id,250);
        $this->assertSame('posted',$doc->fresh()->posting_status);
    }
    public function test_customer_collection_posts_once_and_revalidates_available_due(): void
    {
        [$b,$maker,$first,,$supplier,$variant]=$this->fixture();$this->receipt($b,$maker,$supplier,$variant);
        $order=app(Sales::class)->create($b,['request_key'=>'fin-test-order','items'=>[['variant_id'=>$variant->id,'quantity'=>5]]],'admin');
        $this->workflow($b,'receivables','collections',[$first]);$service=app(CustomerCollectionService::class);
        $data=['request_key'=>$this->key(),'document_id'=>$order->id,'amount'=>300,'method'=>'cash'];$doc=$service->submit($b,$maker,$data);
        $this->assertEquals(0,$order->fresh()->paid);$this->assertDatabaseCount('payments',0);$this->approve($b,$first,$doc);$this->assertEquals(300,$order->fresh()->paid);$this->balanced($b,'payment',$doc->fresh()->posted_payment_id,300);
        $pending=$service->submit($b,$maker,array_replace($data,['request_key'=>$this->key(),'amount'=>200]));
        // A separate legitimate sale-side collection consumed part of the balance during review.
        app(Payments::class)->payOrder($b,$order,100,'cash');$this->rejected(fn()=>$this->approve($b,$first,$pending),'amount');
        $this->assertSame('Pending',$this->queue($pending)->fresh()->approval_status);$this->assertSame('not_posted',$pending->fresh()->posting_status);$this->assertEquals(400,$order->fresh()->paid);$this->assertDatabaseCount('payments',2);
    }
    public function test_changed_expense_and_overdue_business_day_cannot_post(): void
    {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'expenses','new-expense',[$first]);$service=app(ExpenseService::class);
        $data=['request_key'=>$this->key(),'description'=>'Expense','amount'=>150,'method'=>'cash','expense_date'=>today()->toDateString()];
        $doc=$service->submit($b,$maker,$data);$doc->update(['amount'=>151]);$this->rejected(fn()=>$this->approve($b,$first,$doc),'approval');
        $pending=$service->submit($b,$maker,array_replace($data,['request_key'=>$this->key()]));
        $state=app(BusinessDateService::class)->current($b);$state->update(['manual_mode'=>true,'open_date'=>today()->subDays(3)->toDateString()]);
        $this->rejected(fn()=>$this->approve($b,$first,$pending),'business_date');$this->assertSame('Pending',$pending->fresh()->approval_status);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('approval_decisions',0);
    }
    public function test_cross_business_actor_cannot_submit_or_review(): void
    {
        [$b,$maker,$first]=$this->fixture();$this->workflow($b,'expenses','new-expense',[$first]);$service=app(ExpenseService::class);
        $data=['request_key'=>$this->key(),'description'=>'Expense','amount'=>50,'method'=>'cash','expense_date'=>today()->toDateString()];$doc=$service->submit($b,$maker,$data);
        $otherOwner=User::create(['name'=>'Other','email'=>'fin-other@test.local','approval_status'=>'Approved']);$other=Business::create(['owner_id'=>$otherOwner->id,'category_id'=>$b->category_id,'name'=>'Other','domain'=>'fin-other','approval_status'=>'Approved']);
        try{$service->submit($other,$maker,array_replace($data,['request_key'=>$this->key()]));$this->fail('Cross-tenant submit accepted');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        try{app(ApprovalEngine::class)->decide($other,$first,$this->queue($doc)->id,'Approved',null,1);$this->fail('Cross-tenant approval accepted');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertDatabaseCount('expenses',1);$this->assertDatabaseCount('journals',0);
    }
}
