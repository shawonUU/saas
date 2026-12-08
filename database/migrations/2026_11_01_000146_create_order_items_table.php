<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('variants');
            $table->string('name');
            $table->decimal('quantity', 16, 3);
            $table->decimal('returned_quantity', 16, 3)->default(0);
            $table->decimal('price', 16, 2);
            $table->decimal('cost', 22, 5);
            $table->decimal('line_total', 16, 2);
            $table->erpCommonColumns();
            $table->string('kitchen_status', 20)->nullable();
            $table->unsignedBigInteger('kitchen_station_id')->nullable();
            $table->unsignedInteger('kitchen_batch')->default(0);
            $table->text('kitchen_note')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('preparing_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->json('modifier_snapshot')->nullable();
            $table->json('recipe_snapshot')->nullable();
            $table->decimal('base_price', 18, 2)->nullable();
            $table->index(['business_id', 'order_id', 'kitchen_status'], 'order_items_kitchen_idx');
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('order_items');
        Schema::table('order_items', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('order_items'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('order_items', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
