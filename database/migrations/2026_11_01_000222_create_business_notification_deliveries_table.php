<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('business_user_id');
            $table->uuid('notification_id');
            $table->string('channel', 24);
            $table->unsignedBigInteger('target_id')->default(0);
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('claimed_at')->nullable();
            $table->string('claim_token', 64)->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('failure_code', 100)->nullable();
            $table->timestamps();
            $table->unique(['notification_id', 'channel', 'target_id'], 'notice_delivery_unique');
            $table->index(['status', 'available_at'], 'notice_delivery_ready_idx');
            $table->index(['business_id', 'business_user_id'], 'notice_delivery_user_idx');
            $table->unsignedTinyInteger('priority')->default(0);
            $table->index(['status', 'priority', 'id'], 'notice_delivery_priority_idx');
            $table->string('provider_sid', 34)->nullable()->unique();
            $table->string('provider_status', 24)->nullable();
            $table->unsignedInteger('provider_error_code')->nullable();
            $table->timestamp('provider_checked_at')->nullable();
            $table->timestamp('provider_next_check_at')->nullable()->index();
            $table->timestamp('retired_at')->nullable();
            $table->index(['business_id', 'status', 'updated_at'], 'notice_retention_idx');
            $table->index(['status', 'claimed_at', 'id'], 'notice_delivery_stale_idx');
            $table->index(['status', 'created_at', 'id'], 'notice_delivery_age_idx');
            $table->index(['business_id', 'status', 'available_at'], 'notice_delivery_due_tenant_idx');
            $table->index(['business_id', 'created_at'], 'notice_delivery_tenant_date_idx');
            $table->index(['created_at', 'status'], 'notice_delivery_global_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_deliveries');
    }
};
