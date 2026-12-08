<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_settlement_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('gateway_payment_id');
            $table->decimal('gross', 16, 2);
            $table->decimal('fee', 16, 2);
            $table->string('reference', 100);
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->string('posting_status', 24)->default('not_posted');
            $table->timestamp('posted_at')->nullable();
            $table->date('posting_business_date')->nullable();
            $table->unique(['business_id', 'request_key'], 'gateway_settlement_key_unique');
            $table->index(['business_id', 'gateway_payment_id', 'approval_status'], 'gateway_settlement_status');
            $table->erpCommonColumns();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_settlement_requests');
    }
};
