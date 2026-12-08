<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_in_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->string('type', 24);
            $table->string('reference', 80);
            $table->string('note')->nullable();
            $table->decimal('total', 16, 2);
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->string('posting_status', 24)->default('not_posted');
            $table->timestamp('posted_at')->nullable();
            $table->date('posting_business_date')->nullable();
            $table->unique(['business_id', 'request_key']);
            $table->unique(['business_id', 'reference']);
            $table->index(['business_id', 'branch_id', 'id']);
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_in_receipts');
    }
};
