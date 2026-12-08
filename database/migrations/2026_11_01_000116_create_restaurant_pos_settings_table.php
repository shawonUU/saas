<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_pos_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->unique();
            $table->string('kitchen_mode', 16)->default('optional');
            $table->boolean('auto_send_to_kitchen')->default(false);
            $table->string('default_service', 20)->default('takeaway');
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_pos_settings');
    }
};
