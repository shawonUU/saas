<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_phone_budgets', function (Blueprint $table): void {
            $table->string('bucket', 64);
            $table->date('utc_day');
            $table->unsignedInteger('used')->default(0);
            $table->primary(['bucket', 'utc_day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_phone_budgets');
    }
};
