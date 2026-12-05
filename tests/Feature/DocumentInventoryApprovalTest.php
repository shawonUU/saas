<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,Menu,Module,User};
use App\Models\Configurations\{Product,Supplier,Variant,Warehouse};
use App\Models\{ChildMenu};
use App\Models\Inventory\WarehouseStock;
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Inventory\Movements\StockTransfer\StockTransferService;
use App\Services\Public\Business\Admin\Inventory\Movements\StockAdjustment\StockAdjustmentService;
use App\Services\Public\Business\Admin\Inventory\Movements\Wastage\WastageService;
use App\Services\Public\Business\Admin\Finance\Ledger\JournalEntries\Accounting;
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\ApprovalEngine;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DocumentInventoryApprovalTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $owner=User::create(['name'=>'Owner','email'=>'inv-owner@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$owner->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>'Inventory shop','domain'=>'inv-shop','approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $ownerRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $staffRole=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $maker=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$owner->id,'role_id'=>$ownerRole->id,'name'=>'Owner','email'=>$owner->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approval=Module::where('slug','approval')->firstOrFail();$menu=Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        $approvers=[];
        foreach([1,2] as $n){
            $u=User::create(['name'=>'Reviewer '.$n,'email'=>'inv-review-'.$n.'@test.local','approval_status'=>'Approved']);
            $person=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$staffRole->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
            BusinessUserAccess::create(['business_user_id'=>$person->id,'module_id'=>$approval->id,'menu_id'=>$menu->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
            $approvers[]=$person;
        }
        $supplier=Supplier::create(['business_id'=>$b->id,'name'=>'Supplier','approval_status'=>'Approved']);
        $product=Product::create(['business_id'=>$b->id,'name'=>'Rice','sku'=>'RICE','price'=>100,'cost'=>70,'track_stock'=>true,'is_active'=>true]);
        $variant=Variant::create(['business_id'=>$b->id,'product_id'=>$product->id,'sku'=>'RICE-1','price'=>100,'cost'=>70,'stock'=>0,'is_active'=>true]);
        $main=app(Inventory::class)->main($b);
        $other=Warehouse::create(['business_id'=>$b->id,'name'=>'Outlet','code'=>'OUT','is_active'=>true]);
        DB::transaction(fn()=>app(Inventory::class)->move($b,$variant,10,'opening',70,'opening',$variant->id));
        return [$b,$maker,$approvers[0],$approvers[1],$variant,$main,$other];
    }
    private function workflow(Business $b,?string $child,array $people): ApprovalWorkflow
    {
        $module=Module::where('slug','inventory')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','movements')->firstOrFail();
        $entry=$child ? ChildMenu::where('menu_id',$menu->id)->where('slug',$child)->firstOrFail() : null;
        $workflow=ApprovalWorkflow::create(['business_id'=>$b->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$entry?->id,'scope_key'=>$entry?'child:'.$entry->id:'menu:'.$menu->id,'name'=>$child??'Movements','is_enabled'=>true]);
        foreach($people as $i=>$person) $workflow->steps()->create(['business_id'=>$b->id,'step_order'=>$i+1,'approver_user_id'=>$person->id]);
        return $workflow;
    }
    private function queue($record): ApprovalRequest { return ApprovalRequest::where('business_id',$record->business_id)->where('subject_table',$record->getTable())->where('subject_id',(string)$record->id)->firstOrFail(); }
    private function qty(Business $b,Variant $v,Warehouse $w): float { return (float)WarehouseStock::where('business_id',$b->id)->where('variant_id',$v->id)->where('warehouse_id',$w->id)->value('quantity'); }
    private function key(): string { return (string)Str::uuid(); }
    private function rejected(callable $fn,string $field): void
    {
        try { $fn();$this->fail('Expected validation failure: '.$field); }
        catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}
    }
    public function test_transfer_saves_before_approval_uses_child_scope_and_posts_once(): void
    {
        [$b,$maker,$first,$second,$v,$main,$other]=$this->fixture();
        $this->workflow($b,null,[$second]);$child=$this->workflow($b,'stock-transfer',[$first,$second]);
        $data=['request_key'=>$this->key(),'from_warehouse_id'=>$main->id,'to_warehouse_id'=>$other->id,'variant_id'=>$v->id,'quantity'=>3];
        $service=app(StockTransferService::class);$doc=$service->submit($b,$maker,$data);$q=$this->queue($doc);
        $this->assertEquals($child->id,$q->workflow_id);$this->assertSame('Pending',$doc->approval_status);$this->assertSame('not_posted',$doc->posting_status);
        $this->assertDatabaseCount('stock_transfers',1);$this->assertDatabaseCount('stock_transfer_items',1);$this->assertDatabaseCount('stock_movements',1);
        $this->assertEquals(10,$this->qty($b,$v,$main));$this->assertEquals(0,$this->qty($b,$v,$other));
        $this->assertSame($doc->id,$service->submit($b,$maker,$data)->id);
        $this->rejected(fn()=>$service->submit($b,$maker,array_replace($data,['quantity'=>4])),'request_key');
        $this->rejected(fn()=>DB::transaction(fn()=>app(Inventory::class)->move($b,$v,-3,'transfer_out',70,'transfer',$doc->id,'Bypass',$main->id)),'approval');
        $engine=app(ApprovalEngine::class);
        try { $engine->decide($b,$second,$q->id,'Approved',null,1);$this->fail('Out-of-order approval accepted'); } catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $engine->decide($b,$first,$q->id,'Approved',null,1);$this->assertDatabaseCount('stock_movements',1);
        $engine->decide($b,$second,$q->id,'Approved',null,2);
        $this->assertSame('posted',$doc->fresh()->posting_status);$this->assertEquals(7,$this->qty($b,$v,$main));$this->assertEquals(3,$this->qty($b,$v,$other));$this->assertEquals(10,$v->fresh()->stock);
        $this->assertDatabaseCount('stock_movements',3);$this->assertDatabaseCount('journals',0);
        $this->rejected(fn()=>$engine->decide($b,$second,$q->id,'Approved',null,2),'approval');$this->assertDatabaseCount('stock_movements',3);
    }
    public function test_adjustment_requires_approval_and_preserves_balanced_journal(): void
    {
        [$b,$maker,$first,,$v,$main]=$this->fixture();$this->workflow($b,'stock-adjustment',[$first]);
        $doc=app(StockAdjustmentService::class)->submit($b,$maker,['request_key'=>$this->key(),'variant_id'=>$v->id,'quantity'=>-2,'note'=>'Count correction']);
        $this->assertDatabaseCount('stock_adjustments',1);$this->assertEquals(10,$v->fresh()->stock);$this->assertDatabaseCount('journals',0);
        $this->rejected(fn()=>app(Accounting::class)->post($b,'stock_adjustment',$doc->id,'Bypass',['6000'=>[140,0],'1300'=>[0,140]]),'approval');
        app(ApprovalEngine::class)->decide($b,$first,$this->queue($doc)->id,'Approved',null,1);
        $this->assertEquals(8,$v->fresh()->stock);$this->assertSame('posted',$doc->fresh()->posting_status);
        $journal=DB::table('journals')->where('business_id',$b->id)->where('source_type','stock_adjustment')->where('source_id',$doc->id)->first();$this->assertNotNull($journal);
        $this->assertEquals(140,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('debit'));$this->assertEquals(140,DB::table('journal_lines')->where('journal_id',$journal->id)->sum('credit'));
    }
    public function test_rejected_wastage_and_cost_change_do_not_post(): void
    {
        [$b,$maker,$first,,$v,$main]=$this->fixture();$this->workflow($b,'wastage',[$first]);
        $service=app(WastageService::class);$data=['request_key'=>$this->key(),'variant_id'=>$v->id,'warehouse_id'=>$main->id,'quantity'=>2,'reason'=>'Damaged'];
        $doc=$service->post($b,$data,$maker);$this->assertNull($doc->posted_at);
        $engine=app(ApprovalEngine::class);$engine->decide($b,$first,$this->queue($doc)->id,'Rejected','Check again',1);
        $this->assertSame('Rejected',$doc->fresh()->approval_status);$this->assertSame('not_posted',$doc->fresh()->posting_status);
        $doc2=$service->post($b,array_replace($data,['request_key'=>$this->key()]),$maker);$v->update(['cost'=>75]);
        $this->rejected(fn()=>$engine->decide($b,$first,$this->queue($doc2)->id,'Approved',null,1),'stock');
        $this->assertSame('Pending',$doc2->fresh()->approval_status);$this->assertEquals(10,$v->fresh()->stock);$this->assertDatabaseCount('stock_movements',1);$this->assertDatabaseCount('journals',0);
    }
    public function test_stock_shortage_at_final_review_rolls_back_decision_and_posting(): void
    {
        [$b,$maker,$first,,$v,$main,$other]=$this->fixture();$this->workflow($b,'stock-transfer',[$first]);
        $doc=app(StockTransferService::class)->submit($b,$maker,['request_key'=>$this->key(),'from_warehouse_id'=>$main->id,'to_warehouse_id'=>$other->id,'variant_id'=>$v->id,'quantity'=>8]);
        DB::transaction(fn()=>app(Inventory::class)->move($b,$v,-5,'sale',70,'test_consumption',123,'Simulated other stock consumption',$main->id));
        $q=$this->queue($doc);$this->rejected(fn()=>app(ApprovalEngine::class)->decide($b,$first,$q->id,'Approved',null,1),'stock');
        $this->assertSame('Pending',$q->fresh()->approval_status);$this->assertSame('not_posted',$doc->fresh()->posting_status);$this->assertDatabaseCount('approval_decisions',0);$this->assertEquals(5,$v->fresh()->stock);$this->assertEquals(0,$this->qty($b,$v,$other));
    }
    public function test_no_workflow_posts_and_changed_snapshot_is_blocked(): void
    {
        [$b,$maker,$first,,$v,$main]=$this->fixture();
        $service=app(WastageService::class);$doc=$service->post($b,['request_key'=>$this->key(),'variant_id'=>$v->id,'warehouse_id'=>$main->id,'quantity'=>1,'reason'=>'Damaged'],$maker);
        $this->assertSame('Approved',$doc->approval_status);$this->assertSame('posted',$doc->posting_status);$this->assertEquals(9,$v->fresh()->stock);$this->assertDatabaseCount('approval_requests',0);$this->assertDatabaseCount('journals',1);
        $this->workflow($b,'stock-adjustment',[$first]);$adjustment=app(StockAdjustmentService::class)->submit($b,$maker,['request_key'=>$this->key(),'variant_id'=>$v->id,'quantity'=>2,'note'=>'Found stock']);
        $adjustment->update(['quantity'=>3]);
        $this->rejected(fn()=>app(ApprovalEngine::class)->decide($b,$first,$this->queue($adjustment)->id,'Approved',null,1),'approval');
        $this->assertEquals(9,$v->fresh()->stock);$this->assertDatabaseCount('journals',1);
    }
}
