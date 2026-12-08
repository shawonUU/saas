<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_day_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('branch_id');
            $table->boolean('manual_mode')->default(false);
            $table->date('open_date');
            $table->string('timezone', 64);
            $table->time('alert_start_time');
            $table->time('closing_deadline');
            $table->unsignedBigInteger('revision')->default(1);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->date('business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'branch_id'], 'branch_day_setting_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_day_settings');
    }
};
