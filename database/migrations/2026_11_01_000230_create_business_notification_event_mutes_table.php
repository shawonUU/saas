<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_event_mutes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('business_user_id');
            $table->string('event_type', 96);
            $table->timestamps();
            $table->unique(['business_id', 'business_user_id', 'event_type'], 'notice_mute_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_event_mutes');
    }
};
