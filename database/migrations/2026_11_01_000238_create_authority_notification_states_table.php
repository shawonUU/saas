<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_notification_states', function (Blueprint $table): void {
            $table->unsignedBigInteger('business_id')->primary();
            $table->string('state', 30);
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_notification_states');
    }
};
