<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_notification_reads', function (Blueprint $table): void {
            $table->unsignedBigInteger('authority_user_id');
            $table->unsignedBigInteger('event_id');
            $table->timestamp('read_at');
            $table->primary(['authority_user_id', 'event_id'], 'auth_notice_read_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_notification_reads');
    }
};
