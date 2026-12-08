<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_mobile_push_devices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('business_user_id');
            $table->string('token_hash', 64)->unique();
            $table->text('encrypted_token');
            $table->string('platform', 12);
            $table->string('session_hash', 64)->index();
            $table->timestamp('registered_at');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'business_user_id', 'revoked_at'], 'mobile_push_recipient_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_mobile_push_devices');
    }
};
