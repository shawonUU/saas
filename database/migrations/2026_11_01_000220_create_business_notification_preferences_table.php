<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('business_user_id');
            $table->boolean('web_push')->default(false);
            $table->boolean('email')->default(false);
            $table->timestamps();
            $table->unique(['business_id', 'business_user_id'], 'notice_preferences_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_preferences');
    }
};
