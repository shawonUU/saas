<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_payment_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->unsignedBigInteger('document_id');
            $table->string('document_no');
            $table->unsignedBigInteger('party_id')->default(0);
            $table->decimal('amount', 16, 2);
            $table->string('method', 20);
            $table->string('reference_no')->nullable();
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->uuid('payment_key');
            $table->unsignedBigInteger('posted_payment_id')->nullable();
            $table->string('posting_status', 24)->default('not_posted');
            $table->timestamp('posted_at')->nullable();
            $table->date('posting_business_date')->nullable();
            $table->unique(['business_id', 'request_key'], 'finance_payment_request_unique');
            $table->unique(['business_id', 'payment_key'], 'finance_payment_post_key_unique');
            $table->unique(['business_id', 'posted_payment_id'], 'finance_payment_posted_id_unique');
            $table->index(['business_id', 'kind', 'posting_status'], 'finance_payment_kind_status_idx');
            $table->erpCommonColumns();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_payment_requests');
    }
};
