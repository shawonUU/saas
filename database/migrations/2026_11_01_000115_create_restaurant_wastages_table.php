<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_wastages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->decimal('quantity', 18, 3);
            $table->decimal('unit_cost', 18, 2);
            $table->text('reason');
            $table->uuid('request_key');
            $table->timestamp('posted_at')->nullable();
            $table->erpCommonColumns();
            $table->unique(['business_id', 'request_key'], 'wastages_request_unique');
            $table->index(['business_id', 'variant_id', 'posted_at'], 'wastages_variant_date_idx');
            $table->index(['business_id', 'warehouse_id'], 'wastages_warehouse_idx');
            $table->string('posting_status', 24)->nullable()->index();
            $table->string('request_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_wastages');
    }
};
