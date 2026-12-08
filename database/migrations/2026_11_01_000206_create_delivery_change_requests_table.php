<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('previous_status', 20);
            $table->string('previous_tracking', 120)->nullable();
            $table->string('delivery_status', 20);
            $table->string('tracking_number', 120)->nullable();
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->string('posting_status', 24)->default('not_posted');
            $table->timestamp('posted_at')->nullable();
            $table->date('posting_business_date')->nullable();
            $table->unique(['business_id', 'request_key'], 'delivery_change_key_unique');
            $table->index(['business_id', 'order_id', 'approval_status'], 'delivery_change_order_status');
            $table->erpCommonColumns();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_change_requests');
    }
};
