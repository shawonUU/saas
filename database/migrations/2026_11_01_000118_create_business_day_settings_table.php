<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_day_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->unique();
            $table->boolean('manual_mode')->default(false);
            $table->date('open_date');
            $table->string('timezone', 64)->default('Asia/Dhaka');
            $table->time('alert_start_time')->default('02:00:00');
            $table->time('closing_deadline')->default('04:00:00');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_day_settings');
    }
};
