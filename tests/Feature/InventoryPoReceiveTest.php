<?php

namespace Tests\Feature;

use App\Models\{Business, BusinessCategory, BusinessRole, BusinessUser, BusinessUserAccess, Menu, Module, User};
use App\Models\Configurations\{Product, Supplier, Variant, Warehouse};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Configurations\Branch\Branch;
use App\Models\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrder;
use App\Models\Public\Business\Admin\Purchase\Receiving\Purchase;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalActionRegistry as Actions, ApprovalEngine};
use App\Services\Public\Business\Admin\Inventory\Movements\Inventory;
use App\Services\Public\Business\Admin\Inventory\PoReceive\PoReceiveService;
use App\Services\Public\Business\Admin\Purchase\PurchaseOrders\PurchaseOrderService;
use App\Services\Public\Business\Admin\Purchase\Receiving\Purchases;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InventoryPoReceiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModuleMenuSeeder::class);
    }

    private function tenant(string $domain = 'po-receive-test'): array
    {
        $user = User::create(['name' => 'Store Manager', 'email' => $domain.'@example.test', 'approval_status' => 'Approved']);
        $business = Business::create([
            'owner_id' => $user->id, 'category_id' => BusinessCategory::where('slug', 'retail')->value('id'),
            'name' => 'Inventory Store', 'domain' => $domain, 'approval_status' => 'Approved',
        ]);
        app(BusinessSubscriptionService::class)->activateBasic($business);
        $role = BusinessRole::create(['business_id' => $business->id, 'name' => 'Owner', 'is_owner' => true, 'approval_status' => 'Approved']);
        $owner = BusinessUser::create([
            'business_id' => $business->id, 'user_id' => $user->id, 'role_id' => $role->id, 'name' => $user->name,
            'email' => $user->email, 'password' => 'test-only-secret', 'approval_status' => 'Approved',
        ]);
        $supplier = Supplier::create(['business_id' => $business->id, 'name' => 'Fresh Supply', 'name_bn' => 'ফ্রেশ সাপ্লাই', 'approval_status' => 'Approved']);

        return [$business, $owner, app(Inventory::class)->main($business), $supplier, $this->item($business, 'RICE')];
    }

    private function item(Business $business, string $sku): Variant
    {
        $product = Product::create([
            'business_id' => $business->id, 'name' => $sku === 'RICE' ? 'Premium rice' : 'Cooking oil',
            'name_bn' => $sku === 'RICE' ? 'প্রিমিয়াম চাল' : 'রান্নার তেল', 'sku' => $sku,
            'price' => 15, 'cost' => 0, 'track_stock' => true, 'is_active' => true, 'approval_status' => 'Approved',
        ]);
        return Variant::create([
            'business_id' => $business->id, 'product_id' => $product->id, 'sku' => $sku.'-1', 'price' => 15,
            'cost' => 0, 'stock' => 0, 'is_active' => true, 'approval_status' => 'Approved',
        ]);
    }

    private function reviewer(Business $business, int $number): BusinessUser
    {
        $role = BusinessRole::firstOrCreate(['business_id' => $business->id, 'name' => 'Reviewer'], ['is_owner' => false, 'approval_status' => 'Approved']);
        $user = User::create(['name' => 'Reviewer '.$number, 'email' => $business->domain.'-reviewer-'.$number.'@example.test', 'approval_status' => 'Approved']);
        $reviewer = BusinessUser::create([
            'business_id' => $business->id, 'user_id' => $user->id, 'role_id' => $role->id, 'name' => $user->name,
            'email' => $user->email, 'password' => 'test-only-secret', 'approval_status' => 'Approved',
        ]);
        $this->grant($reviewer, 'approval', 'pending-approvals', ['can_view' => true, 'can_update' => true]);
        return $reviewer;
    }

    private function grant(BusinessUser $user, string $moduleSlug, string $menuSlug, array $permissions): void
    {
        $module = Module::where('slug', $moduleSlug)->firstOrFail();
        $menu = Menu::where('module_id', $module->id)->where('slug', $menuSlug)->firstOrFail();
        BusinessUserAccess::create([
            'business_user_id' => $user->id, 'module_id' => $module->id, 'menu_id' => $menu->id,
            'approval_status' => 'Approved', ...$permissions,
        ]);
    }

    private function workflow(Business $business, array $reviewers, string $moduleSlug = 'inventory', string $menuSlug = 'po-receive'): ApprovalWorkflow
    {
        $module = Module::where('slug', $moduleSlug)->firstOrFail();
        $menu = Menu::where('module_id', $module->id)->where('slug', $menuSlug)->firstOrFail();
        $workflow = ApprovalWorkflow::create([
            'business_id' => $business->id, 'module_id' => $module->id, 'menu_id' => $menu->id,
            'scope_key' => 'menu:'.$menu->id, 'name' => 'Receive approval', 'is_enabled' => true,
        ]);
        foreach ($reviewers as $index => $reviewer) {
            $workflow->steps()->create(['business_id' => $business->id, 'step_order' => $index + 1, 'approver_user_id' => $reviewer->id]);
        }
        return $workflow;
    }

    private function po(Business $business, BusinessUser $owner, Supplier $supplier, Variant $variant, array $extra = []): PurchaseOrder
    {
        return app(PurchaseOrderService::class)->createDraft($business, $owner, [
            'request_key' => (string) Str::uuid(), 'intent' => 'submit', 'supplier_id' => $supplier->id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'cost' => 7.50]], ...$extra,
        ]);
    }

    private function data(PurchaseOrder $po, float $quantity, array $extra = []): array
    {
        return ['request_key' => (string) Str::uuid(), 'items' => [['id' => $po->items()->firstOrFail()->id, 'quantity' => $quantity]], ...$extra];
    }

    private function queue(Purchase $receipt): ApprovalRequest
    {
        return ApprovalRequest::where('business_id', $receipt->business_id)->where('subject_table', 'purchases')
            ->where('subject_id', (string) $receipt->id)->firstOrFail();
    }

    private function expectValidation(callable $operation, string $field = 'purchase'): void
    {
        try {
            $operation();
            $this->fail('Expected the receipt to be rejected.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());
        }
    }

    private function noPosting(): void
    {
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('journals', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_partial_receipts_post_the_saved_rate_and_payable_once_until_the_po_is_complete(): void
    {
        [$business, $owner, $warehouse, $supplier, $variant] = $this->tenant();
        $po = $this->po($business, $owner, $supplier, $variant);
        $service = app(PoReceiveService::class);
        $data = $this->data($po, 4, ['notes' => 'Supplier challan CH-101']);
        $data['items'][0]['cost'] = 0.01; // A caller cannot override the approved PO rate.
        $receipt = $service->create($business, $data, $owner, $po->id);
        $this->assertSame('posted', $receipt->posting_status);
        $this->assertSame($receipt->id, $service->create($business, $data, $owner, $po->id)->id);
        $this->assertEquals(30, $receipt->total);
        $this->assertEquals(7.50, $receipt->items()->first()->cost);
        $this->assertEquals(4, $variant->fresh()->stock);
        $this->assertEquals(4, $po->items()->first()->received_quantity);
        $this->assertSame('partially_received', $po->fresh()->status);
        $this->assertDatabaseHas('warehouse_stocks', ['warehouse_id' => $warehouse->id, 'variant_id' => $variant->id, 'quantity' => 4]);
        $this->assertDatabaseHas('journals', ['source_type' => 'purchase', 'source_id' => $receipt->id, 'branch_id' => $warehouse->branch_id]);
        $lines = DB::table('journals as j')->join('journal_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')->where('j.source_type', 'purchase')->where('j.source_id', $receipt->id)
            ->orderBy('a.code')->get(['a.code', 'l.debit', 'l.credit'])
            ->map(fn ($line) => [(string) $line->code, (float) $line->debit, (float) $line->credit])->all();
        $this->assertSame([['1300', 30.0, 0.0], ['2000', 0.0, 30.0]], $lines);
        $this->expectValidation(fn () => $service->create($business, [...$data, 'notes' => 'Changed challan'], $owner, $po->id));

        $finalData = $this->data($po, 6);
        $final = $service->create($business, $finalData, $owner, $po->id);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame($final->id, $service->create($business, $finalData, $owner, $po->id)->id);
        $this->assertEquals(10, $variant->fresh()->stock);
        $this->assertEquals(7.50, $variant->fresh()->cost);
        $this->assertEquals(10, $po->items()->first()->received_quantity);
        $this->expectValidation(fn () => $service->create($business, $this->data($po, 1), $owner, $po->id));
        $this->assertDatabaseCount('purchases', 2);
        $this->assertDatabaseCount('po_receipts', 2);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('journals', 2);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_pending_receipts_reserve_quantity_and_only_final_approval_posts_stock(): void
    {
        [$business, $owner, , $supplier, $variant] = $this->tenant();
        $first = $this->reviewer($business, 1);
        $second = $this->reviewer($business, 2);
        $this->workflow($business, [$first, $second]);
        $po = $this->po($business, $owner, $supplier, $variant);
        $service = app(PoReceiveService::class);
        $data = $this->data($po, 6);
        $receipt = $service->create($business, $data, $owner, $po->id);
        $this->assertSame($receipt->id, $service->create($business, $data, $owner, $po->id)->id);
        $this->expectValidation(fn () => $service->create($business, $this->data($po, 5), $owner, $po->id));
        $other = $service->create($business, $this->data($po, 4), $owner, $po->id);
        $this->expectValidation(fn () => app(Purchases::class)->create($business, $this->data($po, 1), $owner, $po->id));
        $this->assertSame([10.0], array_values($service->pendingQuantities($business, $po)));
        $this->assertEquals(0, $po->items()->first()->received_quantity);
        $this->noPosting();

        $queue = $this->queue($receipt);
        $this->assertSame(Actions::PO_RECEIVE, $queue->action_key);
        $engine = app(ApprovalEngine::class);
        $engine->decide($business, $first, $queue->id, 'Approved', null, 1);
        $this->assertSame('Pending', $queue->fresh()->approval_status);
        $this->noPosting();
        $engine->decide($business, $second, $queue->id, 'Approved', null, 2);
        $this->assertSame('posted', $receipt->fresh()->posting_status);
        $this->assertEquals(6, $variant->fresh()->stock);
        $this->assertSame([4.0], array_values($service->pendingQuantities($business, $po)));

        $engine->decide($business, $first, $this->queue($other)->id, 'Rejected', 'Supplier did not send these items', 1);
        $this->assertSame('blocked', $this->queue($other)->execution_status);
        $this->assertNull($this->queue($other)->executed_at);
        $this->assertSame([], $service->pendingQuantities($business, $po));
        $this->assertSame('not_posted', $other->fresh()->posting_status);
        $replacement = $service->create($business, $this->data($po, 4), $owner, $po->id);
        $replacementQueue = $this->queue($replacement);
        $engine->decide($business, $first, $replacementQueue->id, 'Approved', null, 1);
        $engine->decide($business, $second, $replacementQueue->id, 'Approved', null, 2);
        $this->assertSame('received', $po->fresh()->status);
        $this->assertEquals(10, $variant->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('journals', 2);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_existing_and_new_receive_endpoints_share_po_approval_without_changing_direct_purchases(): void
    {
        [$business, $owner, , $supplier, $variant] = $this->tenant();
        $reviewer = $this->reviewer($business, 1);
        $newPolicy = $this->workflow($business, [$reviewer]);
        $po = $this->po($business, $owner, $supplier, $variant);
        $legacy = app(Purchases::class)->create($business, $this->data($po, 2), $owner, $po->id);
        $this->assertSame('Pending', $legacy->approval_status);
        $this->assertSame(Actions::GRN, $this->queue($legacy)->action_key);
        $this->assertEquals($newPolicy->id, $this->queue($legacy)->workflow_id);
        $new = app(PoReceiveService::class)->create($business, $this->data($po, 2), $owner, $po->id);
        $this->assertEquals($newPolicy->id, $this->queue($new)->workflow_id);

        $direct = app(Purchases::class)->create($business, [
            'request_key' => (string) Str::uuid(), 'supplier_id' => $supplier->id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'cost' => 7.50]],
        ], $owner);
        $this->assertSame('posted', $direct->posting_status);
        $this->assertEquals(1, $variant->fresh()->stock);
        $newPolicy->update(['is_enabled' => false]);
        $oldPolicy = $this->workflow($business, [$reviewer], 'purchase', 'receiving');
        $compatible = app(PoReceiveService::class)->create($business, $this->data($po, 2), $owner, $po->id);
        $this->assertSame('Pending', $compatible->approval_status);
        $this->assertEquals($oldPolicy->id, $this->queue($compatible)->workflow_id);
        $newPolicy->update(['is_enabled' => true]);
        $this->expectValidation(fn () => app(PoReceiveService::class)->create($business, $this->data($po, 1), $owner, $po->id), 'approval');
        $this->assertDatabaseCount('purchases', 4);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('journals', 1);
    }

    public function test_receiving_rejects_foreign_po_lines_wrong_branch_and_payment_or_precision_tampering(): void
    {
        [$business, $owner, , $supplier, $variant] = $this->tenant();
        $po = $this->po($business, $owner, $supplier, $variant);
        [$foreign, $foreignOwner, , $foreignSupplier, $foreignVariant] = $this->tenant('foreign-receive');
        $foreignPo = $this->po($foreign, $foreignOwner, $foreignSupplier, $foreignVariant);
        $service = app(PoReceiveService::class);
        foreach ([[$foreignPo->id, $this->data($foreignPo, 1)], [$po->id, $this->data($foreignPo, 1)]] as [$id, $data]) {
            try {
                $service->create($business, $data, $owner, $id);
                $this->fail('A receipt used another business or order line.');
            } catch (ModelNotFoundException $error) {
                $this->assertNotEmpty($error->getIds());
            }
        }
        $this->expectValidation(fn () => $service->create($business, $this->data($po, 1), $owner), 'purchase_order_id');
        $this->expectValidation(fn () => $service->create($business, $this->data($po, 1, ['pay_amount' => 1]), $owner, $po->id), 'pay_amount');
        $this->expectValidation(fn () => $service->create($business, $this->data($po, 1, ['payment_method' => 'cash']), $owner, $po->id), 'payment_method');
        $this->expectValidation(fn () => $service->create($business, $this->data($po, 0.0001), $owner, $po->id), 'items.0.quantity');
        $this->expectValidation(fn () => $service->create($business, $this->data($po, 0), $owner, $po->id));
        $outlet = Branch::create(['business_id' => $business->id, 'code' => 'OUTLET', 'name' => 'Outlet', 'approval_status' => 'Approved', 'is_active' => true]);
        request()->attributes->set('current_branch', $outlet);
        try {
            $service->create($business, $this->data($po, 1), $owner, $po->id);
            $this->fail('A receipt was created in a different branch.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertDatabaseCount('purchases', 0);
        $this->noPosting();
    }

    public function test_final_approval_revalidates_source_cost_and_receipt_snapshot_before_any_posting(): void
    {
        [$business, $owner, , $supplier, $variant] = $this->tenant();
        $oil = $this->item($business, 'OIL');
        $reviewer = $this->reviewer($business, 1);
        $this->workflow($business, [$reviewer]);
        $po = $this->po($business, $owner, $supplier, $variant, ['items' => [
            ['variant_id' => $variant->id, 'quantity' => 10, 'cost' => 7.50],
            ['variant_id' => $oil->id, 'quantity' => 10, 'cost' => 12],
        ]]);
        $items = $po->items()->orderBy('id')->get();
        $receipt = app(PoReceiveService::class)->create($business, [
            'request_key' => (string) Str::uuid(),
            'items' => $items->map(fn ($item) => ['id' => $item->id, 'quantity' => 3])->all(),
        ], $owner, $po->id);
        $queue = $this->queue($receipt);
        $engine = app(ApprovalEngine::class);
        $items[1]->update(['cost' => 13]);
        $this->expectValidation(fn () => $engine->decide($business, $reviewer, $queue->id, 'Approved', null, 1));
        $this->assertSame('Pending', $queue->fresh()->approval_status);
        $this->assertDatabaseCount('approval_decisions', 0);
        $this->noPosting();
        $items[1]->update(['cost' => 12]);
        $line = $receipt->items()->firstOrFail();
        $line->update(['deleted_at' => now()]);
        $this->expectValidation(fn () => $engine->decide($business, $reviewer, $queue->id, 'Approved', null, 1), 'approval');
        $this->noPosting();
        $line->update(['deleted_at' => null]);
        $engine->decide($business, $reviewer, $queue->id, 'Approved', null, 1);
        $this->assertSame('posted', $receipt->fresh()->posting_status);
        $this->assertEquals(3, $variant->fresh()->stock);
        $this->assertEquals(3, $oil->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('journals', 1);
    }

    private function capture(TestResponse $response, string $name): void
    {
        if ($directory = getenv('WORKFLOW_PREVIEW_DIR')) {
            if (!is_dir($directory)) mkdir($directory, 0755, true);
            file_put_contents($directory.'/'.$name.'.html', $response->getContent());
        }
    }

    public function test_receive_screens_show_available_quantities_history_and_bilingual_stock_in_accounting(): void
    {
        [$business, $owner, , $supplier, $variant] = $this->tenant();
        $oil = $this->item($business, 'OIL');
        $po = $this->po($business, $owner, $supplier, $variant, ['items' => [
            ['variant_id' => $variant->id, 'quantity' => 2, 'cost' => 7.50],
            ['variant_id' => $oil->id, 'quantity' => 5, 'cost' => 12],
        ]]);
        $items = $po->items()->orderBy('id')->get();
        $service = app(PoReceiveService::class);
        $posted = $service->create($business, $this->data($po, 2), $owner, $po->id);
        $reviewer = $this->reviewer($business, 1);
        $this->workflow($business, [$reviewer]);
        $pending = $service->create($business, [
            'request_key' => (string) Str::uuid(), 'items' => [['id' => $items[1]->id, 'quantity' => 2]],
        ], $owner, $po->id);
        $base = 'http://admin.'.$business->domain.'.'.config('saas.domain');
        $this->actingAs($owner, 'business_admin');
        $index = $this->get($base.'/inventory/po-receive')->assertOk()->assertSeeText('PO Receive')->assertSeeText('Fresh Supply');
        $this->get($base.'/inventory/po-receive?status=partial')->assertOk()->assertViewHas('records', fn ($records) => $records->count() === 1 && $records->first()->id === $po->id);
        $show = $this->get($base.'/inventory/po-receive/'.$po->id)->assertOk()
            ->assertSeeText('Premium rice')->assertSeeText('Cooking oil')->assertSeeText('Receipt history')
            ->assertSeeText($posted->purchase_no)->assertSeeText($pending->purchase_no)
            ->assertViewHas('available', [$items[0]->id => 0.0, $items[1]->id => 3.0])
            ->assertSee('name="items[0][quantity]" value="0"', false);
        $stockIn = $this->get($base.'/inventory/stock-in')->assertOk()->assertViewHas('canViewPoReceive', true)->assertSeeText('Stock source / accounting');
        $this->get($base.'/purchase/purchase-orders/'.$po->id)->assertOk()->assertSeeText('Premium rice')->assertSeeText('Open PO Receive');
        $this->capture($index, 'inventory-po-receive');
        $this->capture($show, 'inventory-po-receive-detail');
        $this->capture($stockIn, 'inventory-stock-in');
        $this->withSession(['portal_lang' => 'bn']);
        $bn = $this->get($base.'/inventory/po-receive/'.$po->id)->assertOk()->assertSeeText('গ্রহণের ইতিহাস')->assertSeeText('প্রিমিয়াম চাল');
        $this->capture($bn, 'inventory-po-receive-detail-bn');
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->from($base.'/inventory/po-receive/'.$po->id)->post($base.'/inventory/po-receive/'.$po->id, [
            'request_key' => (string) Str::uuid(), 'items' => [['id' => $items[1]->id, 'quantity' => 0.0001]],
        ])->assertRedirect()->assertSessionHasErrors(['items.0.quantity' => 'গ্রহণের পরিমাণে দশমিকের পরে সর্বোচ্চ ৩ ঘর দেওয়া যাবে।']);
        $this->get($base.'/inventory/po-receive/'.$po->id)->assertOk()->assertSeeText('গ্রহণের পরিমাণে দশমিকের পরে সর্বোচ্চ ৩ ঘর দেওয়া যাবে।');
        $stockInBn = $this->get($base.'/inventory/stock-in')->assertOk()->assertSeeText('স্টক ইন');
        $this->capture($stockInBn, 'inventory-stock-in-bn');
        $this->withSession(['portal_lang' => 'en']);
        $this->post($base.'/inventory/po-receive/'.$po->id, [
            'request_key' => (string) Str::uuid(), 'items' => [
                ['id' => $items[0]->id, 'quantity' => 0], ['id' => $items[1]->id, 'quantity' => 3],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(0, $oil->fresh()->stock);
        $this->assertSame([5.0], array_values($service->pendingQuantities($business, $po)));
        $this->assertDatabaseCount('purchases', 3);
    }

    public function test_view_only_receivers_cannot_post_and_stock_in_permission_does_not_grant_po_receiving(): void
    {
        [$business, $owner, , $supplier, $variant] = $this->tenant();
        $po = $this->po($business, $owner, $supplier, $variant);
        $viewer = $this->reviewer($business, 1);
        $this->grant($viewer, 'inventory', 'po-receive', ['can_view' => true, 'can_create' => false]);
        $stockClerk = $this->reviewer($business, 2);
        $this->grant($stockClerk, 'inventory', 'stock-in', ['can_view' => true, 'can_create' => true]);
        $base = 'http://admin.'.$business->domain.'.'.config('saas.domain').'/inventory';
        $this->actingAs($viewer, 'business_admin')->get($base.'/po-receive/'.$po->id)
            ->assertOk()->assertViewHas('canReceive', false)->assertDontSee('id="po-receive-submit"', false);
        $this->post($base.'/po-receive/'.$po->id, $this->data($po, 1))->assertForbidden();
        $this->flushSession();
        $this->actingAs($stockClerk, 'business_admin')->get($base.'/po-receive')->assertForbidden();
        $this->post($base.'/po-receive/'.$po->id, $this->data($po, 1))->assertForbidden();
        $this->assertDatabaseCount('purchases', 0);
        $this->noPosting();
    }
}
