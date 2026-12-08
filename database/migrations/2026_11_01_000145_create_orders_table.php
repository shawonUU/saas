<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable();
            $table->string('order_no');
            $table->string('request_key', 90)->nullable();
            $table->string('channel', 24)->default('admin');
            $table->string('status', 24)->default('confirmed');
            $table->enum('delivery_status', ['pending', 'packed', 'shipped', 'delivered'])->default('pending');
            $table->string('tracking_number')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone')->nullable();
            $table->text('customer_address')->nullable();
            $table->decimal('subtotal', 16, 2);
            $table->decimal('discount', 16, 2)->default(0);
            $table->decimal('shipping', 16, 2)->default(0);
            $table->decimal('tax', 16, 2)->default(0);
            $table->decimal('total', 16, 2);
            $table->decimal('paid', 16, 2)->default(0);
            $table->decimal('credited', 16, 2)->default(0);
            $table->unique(['business_id', 'order_no']);
            $table->unique(['business_id', 'request_key']);
            $table->index(['business_id', 'created_at']);
            $table->erpCommonColumns();
            $table->string('customer_email')->nullable();
            $table->string('coupon_code')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->string('service_type', 20)->nullable();
            $table->unsignedBigInteger('dining_table_id')->nullable();
            $table->unsignedSmallInteger('guest_count')->default(1);
            $table->text('restaurant_notes')->nullable();
            $table->unsignedInteger('restaurant_version')->default(1);
            $table->unsignedBigInteger('restaurant_tax_id')->nullable();
            $table->timestamp('restaurant_closed_at')->nullable();
            $table->decimal('restaurant_tendered', 18, 2)->default(0);
            $table->decimal('restaurant_change', 18, 2)->default(0);
            $table->index(['business_id', 'channel', 'status'], 'orders_restaurant_status_idx');
            $table->index(['business_id', 'posted_at'], 'orders_business_posted_idx');
            $table->index(['business_id', 'dining_table_id', 'restaurant_closed_at'], 'orders_restaurant_table_idx');
            $table->json('restaurant_workflow')->nullable();
            $table->string('posting_status', 24)->nullable()->index();
            $table->date('posting_business_date')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->longText('approval_input')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('orders');
        Schema::table('orders', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('orders'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('orders', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
