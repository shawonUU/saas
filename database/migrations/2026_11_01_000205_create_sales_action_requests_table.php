<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_action_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->unsignedBigInteger('document_id');
            $table->string('document_no');
            $table->decimal('amount', 16, 2);
            $table->string('reason')->nullable();
            $table->string('method', 20)->nullable();
            $table->string('reference_no')->nullable();
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->string('posting_status', 24)->default('not_posted');
            $table->timestamp('posted_at')->nullable();
            $table->date('posting_business_date')->nullable();
            $table->unique(['business_id', 'request_key'], 'sales_action_request_unique');
            $table->erpCommonColumns();
            $table->index(['business_id', 'kind', 'document_id', 'approval_status'], 'sales_action_document_status');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_action_requests');
    }
};
