<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_phones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('business_user_id');
            $table->text('encrypted_phone')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->text('pending_phone')->nullable();
            $table->string('pending_nonce', 36)->nullable();
            $table->string('pending_sid', 34)->nullable();
            $table->string('pending_session', 64)->nullable();
            $table->timestamp('pending_expires_at')->nullable();
            $table->timestamp('last_start_at')->nullable();
            $table->unsignedSmallInteger('pending_attempts')->default(0);
            $table->boolean('checking')->default(false);
            $table->timestamps();
            $table->unique(['business_id', 'business_user_id'], 'notice_phone_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_phones');
    }
};
