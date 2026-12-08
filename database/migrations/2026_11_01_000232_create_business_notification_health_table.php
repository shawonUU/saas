<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_health', function (Blueprint $table): void {
            $table->string('component', 32)->primary();
            $table->timestamp('last_started_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_health');
    }
};
