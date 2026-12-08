<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('business_user_id');
            $table->string('endpoint_hash', 64)->unique();
            $table->string('session_hash', 64)->index();
            $table->text('encrypted_subscription');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'business_user_id', 'revoked_at'], 'notice_push_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_push_subscriptions');
    }
};
