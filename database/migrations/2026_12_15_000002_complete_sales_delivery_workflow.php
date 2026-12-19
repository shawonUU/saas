<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Additive upgrade. Take a database snapshot: MySQL DDL is not transactional. */
return new class extends Migration
{
    private const DELIVERY = ['pending', 'ready', 'packed', 'shipped', 'delivered', 'failed', 'returned'];

    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('The sales delivery upgrade supports MySQL and isolated SQLite tests.');
        }
        if (DB::getDriverName() === 'sqlite' && !app()->environment('testing')) {
            throw new RuntimeException('Production sales delivery requires MySQL native ENUM columns.');
        }
        // Check every existing finite value BEFORE the first implicit-commit ALTER.
        $this->checkValues('orders', 'channel', ['online', 'admin', 'pos', 'restaurant']);
        $this->checkValues('orders', 'order_type', ['standard', 'retail_pos', 'restaurant']);
        $this->checkValues('orders', 'delivery_status', self::DELIVERY);
        $this->checkValues('orders', 'delivery_method', ['courier', 'own_rider']);
        $this->checkValues('delivery_change_requests', 'previous_status', self::DELIVERY);
        $this->checkValues('delivery_change_requests', 'delivery_status', self::DELIVERY);

        if (!Schema::hasColumn('orders', 'order_type')) {
            Schema::table('orders', fn (Blueprint $t) => $t->enum('order_type', ['standard', 'retail_pos', 'restaurant'])->default('standard'));
        }
        // Preserve POS/restaurant identity separately, including soft-deleted history.
        // Do not rewrite approval_input/request hashes: old snapshots retain their shape.
        DB::table('orders')->where('channel', 'pos')->update(['order_type' => 'retail_pos', 'channel' => 'admin']);
        DB::table('orders')->where('channel', 'restaurant')->update(['order_type' => 'restaurant', 'channel' => 'admin']);
        Schema::table('orders', function (Blueprint $t): void {
            $t->enum('channel', ['online', 'admin'])->default('admin')->change();
            $t->enum('delivery_status', self::DELIVERY)->default('pending')->change();
        });
        $columns = Schema::getColumnListing('orders');
        Schema::table('orders', function (Blueprint $t) use ($columns): void {
            if (!in_array('delivery_method', $columns, true)) $t->enum('delivery_method', ['courier', 'own_rider'])->default('courier');
            foreach (['courier_name' => 120, 'rider_name' => 120, 'rider_phone' => 40, 'delivery_failure_reason' => 500] as $name => $size) {
                if (!in_array($name, $columns, true)) $t->string($name, $size)->nullable();
            }
            if (!in_array('delivery_instructions', $columns, true)) $t->text('delivery_instructions')->nullable();
            foreach (['delivery_ready_at', 'dispatched_at', 'delivered_at', 'delivery_returned_at'] as $name) {
                if (!in_array($name, $columns, true)) $t->timestamp($name)->nullable();
            }
            if (!in_array('delivery_attempts', $columns, true)) $t->unsignedInteger('delivery_attempts')->default(0);
            if (!in_array('delivery_version', $columns, true)) $t->unsignedInteger('delivery_version')->default(1);
        });
        // Old online orders were delivery orders. Do not guess historical delivery dates.
        DB::table('orders')->where('channel', 'online')->whereNull('service_type')->update(['service_type' => 'delivery']);
        // Packed/shipped/delivered records stay in Logistics, even without a new ready timestamp.
        DB::table('orders')->whereIn('delivery_status', ['shipped', 'delivered'])->where('delivery_attempts', 0)->update(['delivery_attempts' => 1]);

        if (Schema::hasTable('delivery_change_requests')) {
            $requestColumns = Schema::getColumnListing('delivery_change_requests');
            Schema::table('delivery_change_requests', function (Blueprint $t) use ($requestColumns): void {
                $t->enum('previous_status', self::DELIVERY)->change();
                $t->enum('delivery_status', self::DELIVERY)->change();
                if (!in_array('expected_version', $requestColumns, true)) $t->unsignedInteger('expected_version')->nullable();
                if (!in_array('details', $requestColumns, true)) $t->json('details')->nullable();
                if (!in_array('reason', $requestColumns, true)) $t->string('reason', 500)->nullable();
            });
        }
        foreach (['return_items', 'ecommerce_return_requests'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'restock')) {
                Schema::table($table, fn (Blueprint $t) => $t->boolean('restock')->default(true));
            }
        }
        if (!Schema::hasIndex('orders', 'orders_delivery_queue_idx')) {
            Schema::table('orders', fn (Blueprint $t) => $t->index(['business_id', 'branch_id', 'service_type', 'delivery_status'], 'orders_delivery_queue_idx'));
        }
        if (!Schema::hasIndex('orders', 'orders_type_state_idx')) {
            Schema::table('orders', fn (Blueprint $t) => $t->index(['business_id', 'order_type', 'status'], 'orders_type_state_idx'));
        }
    }

    private function checkValues(string $table, string $column, array $allowed): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) return;
        $unknown = DB::table($table)->whereNotNull($column)->whereNotIn($column, $allowed)->distinct()->limit(20)->pluck($column)->all();
        if ($unknown) {
            throw new RuntimeException("Unsupported {$table}.{$column} values: ".json_encode($unknown).'. Review existing data before this migration. No upgrade DDL has run.');
        }
    }

    public function down(): void
    {
        // Shrinking an enum would lose new operational history and cannot infer POS origin.
        throw new RuntimeException('Restore the paired pre-upgrade source and database snapshot to roll back the sales delivery workflow. Automatic data-loss rollback is disabled.');
    }
};
