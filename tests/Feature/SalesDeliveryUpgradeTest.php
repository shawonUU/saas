<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SalesDeliveryUpgradeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // This migration fixture always creates its own empty in-memory connection.
        config(['database.connections.workflow_upgrade_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection('workflow_upgrade_test');
        Schema::create('orders', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('business_id')->default(1); $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('channel')->default('admin'); $t->string('status')->default('confirmed');
            $t->string('service_type')->nullable();
            $t->enum('delivery_status', ['pending', 'packed', 'shipped', 'delivered'])->default('pending');
            $t->text('approval_input')->nullable();
        });
        Schema::create('delivery_change_requests', function (Blueprint $t): void {
            $t->id(); $t->string('previous_status'); $t->string('delivery_status');
        });
        Schema::create('return_items', fn (Blueprint $t) => $t->id());
        Schema::create('ecommerce_return_requests', fn (Blueprint $t) => $t->id());
    }

    private function upgrade(): void
    {
        (require database_path('migrations/2026_12_15_000002_complete_sales_delivery_workflow.php'))->up();
    }

    public function test_upgrade_preserves_pos_restaurant_identity_delivery_and_pending_approval_input(): void
    {
        $snapshot = '{"channel":"pos","data":{"payment_mode":"due"}}';
        DB::table('orders')->insert([
            ['channel' => 'pos', 'delivery_status' => 'pending', 'approval_input' => $snapshot],
            ['channel' => 'restaurant', 'delivery_status' => 'pending', 'approval_input' => null],
            ['channel' => 'online', 'delivery_status' => 'shipped', 'approval_input' => null],
            ['channel' => 'admin', 'delivery_status' => 'delivered', 'approval_input' => null],
        ]);
        DB::table('delivery_change_requests')->insert(['previous_status' => 'packed', 'delivery_status' => 'shipped']);
        DB::table('return_items')->insert(['id' => 1]);
        $this->upgrade();
        $rows = DB::table('orders')->orderBy('id')->get();
        $this->assertSame(['admin', 'admin', 'online', 'admin'], $rows->pluck('channel')->all());
        $this->assertSame(['retail_pos', 'restaurant', 'standard', 'standard'], $rows->pluck('order_type')->all());
        $this->assertSame($snapshot, $rows[0]->approval_input);
        $this->assertSame('shipped', $rows[2]->delivery_status);
        $this->assertSame('delivery', $rows[2]->service_type);
        $this->assertNull($rows[2]->dispatched_at, 'Do not fabricate historical dispatch timestamps.');
        $this->assertSame(1, (int)$rows[2]->delivery_attempts);
        $this->assertSame(1, (int)DB::table('return_items')->value('restock'));
        $this->assertTrue(Schema::hasColumn('delivery_change_requests', 'expected_version'));
        $this->upgrade(); // A partially retried deployment must remain safe.
        $this->assertSame(4, DB::table('orders')->count());
        $this->assertSame('retail_pos', DB::table('orders')->where('id', 1)->value('order_type'));
    }

    public function test_unknown_source_fails_preflight_before_any_upgrade_column_is_added(): void
    {
        DB::table('orders')->insert(['channel' => 'unreviewed_import']);
        try {
            $this->upgrade();
            $this->fail('An unknown source must not be silently coerced to admin.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('orders.channel', $e->getMessage());
        }
        $this->assertFalse(Schema::hasColumn('orders', 'order_type'));
        $this->assertSame('unreviewed_import', DB::table('orders')->value('channel'));
    }

    public function test_database_rejects_legacy_channel_after_upgrade(): void
    {
        $this->upgrade();
        DB::table('orders')->insert(['channel' => 'admin', 'order_type' => 'retail_pos']);
        $this->expectException(QueryException::class);
        DB::table('orders')->insert(['channel' => 'pos']);
    }
}
