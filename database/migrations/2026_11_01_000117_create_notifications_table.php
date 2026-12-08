<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at'], 'notif_recipient_read_idx');
            $table->unsignedBigInteger('business_id')->nullable()->index();
            $table->string('event_key', 64)->nullable();
            $table->unique(['business_id', 'notifiable_type', 'notifiable_id', 'event_key'], 'business_notice_event_unique');
            $table->unsignedBigInteger('approval_event_id')->nullable()->unique();
            $table->unsignedBigInteger('approval_request_id')->nullable()->index();
            $table->string('category', 32)->nullable();
            $table->unsignedBigInteger('operation_event_id')->nullable()->index();
            $table->index(['notifiable_type', 'notifiable_id', 'created_at'], 'notice_recipient_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
