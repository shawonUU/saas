<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_phone_consents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('business_user_id');
            $table->unsignedBigInteger('phone_id');
            $table->string('channel', 24);
            $table->timestamp('consented_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'business_user_id', 'channel', 'revoked_at'], 'notice_phone_consent_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_phone_consents');
    }
};
