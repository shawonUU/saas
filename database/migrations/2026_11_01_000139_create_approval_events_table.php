<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('approval_request_id')->index();
            $table->unsignedBigInteger('recipient_id');
            $table->string('event_type', 32);
            $table->string('event_key', 64);
            $table->unsignedInteger('step_order');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'event_key'], 'approval_event_unique');
            $table->index(['business_id', 'recipient_id', 'read_at'], 'approval_event_recipient_idx');
            $table->timestamp('notification_synced_at')->nullable()->index();
            $table->boolean('notification_delivery_requested')->default(false);
            $table->timestamp('notification_retry_at')->nullable();
            $table->index(['notification_synced_at', 'notification_retry_at', 'id'], 'notice_approval_import_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_events');
    }
};
