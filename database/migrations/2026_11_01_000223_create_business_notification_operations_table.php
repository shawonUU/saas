<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_operations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->string('event_type', 70);
            $table->unsignedBigInteger('source_id');
            $table->string('occurrence', 40)->default('once');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('other_branch_id')->nullable();
            $table->string('document_label', 100)->nullable();
            $table->timestamp('source_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('retry_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'event_type', 'source_id', 'occurrence'], 'notice_operation_unique');
            $table->index(['event_type', 'source_id', 'occurrence'], 'notice_operation_source_idx');
            $table->index(['processed_at', 'retry_at', 'id'], 'notice_operation_ready_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_operations');
    }
};
