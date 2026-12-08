<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_phone_suppressions', function (Blueprint $table): void {
            $table->id();
            $table->string('channel', 12);
            $table->string('phone_hash', 64);
            $table->timestamp('blocked_at');
            $table->timestamp('released_at')->nullable();
            $table->unique(['channel', 'phone_hash'], 'notice_phone_block_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_phone_suppressions');
    }
};
