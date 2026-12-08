<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('variant_id')->constrained('variants');
            $table->decimal('quantity', 16, 3);
            $table->decimal('unit_cost', 16, 2);
            $table->string('note', 255);
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->string('posting_status', 24)->default('not_posted')->index();
            $table->timestamp('posted_at')->nullable();
            $table->unique(['business_id', 'request_key'], 'adjustment_document_request_unique');
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
    }
};
