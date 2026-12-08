<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_automation', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->unique();
            $table->boolean('daily')->default(false);
            $table->boolean('weekly')->default(false);
            $table->boolean('reminder')->default(false);
            $table->string('timezone', 64)->default('Asia/Dhaka');
            $table->string('run_time', 5)->default('09:00');
            $table->unsignedTinyInteger('weekday')->default(1);
            $table->unsignedSmallInteger('min_age_hours')->default(24);
            $table->unsignedSmallInteger('retention_days')->default(0);
            $table->date('last_daily')->nullable();
            $table->date('last_weekly')->nullable();
            $table->date('last_reminder')->nullable();
            $table->string('revision', 36);
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
            $table->boolean('sales_report')->default(false);
            $table->date('last_sales_report')->nullable();
            $table->boolean('stock_report')->default(false);
            $table->date('last_stock_report')->nullable();
            $table->boolean('finance_report')->default(false);
            $table->date('last_finance_report')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_automation');
    }
};
