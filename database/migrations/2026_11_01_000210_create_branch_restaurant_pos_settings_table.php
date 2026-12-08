<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_restaurant_pos_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('kitchen_mode', 12);
            $table->boolean('auto_send_to_kitchen');
            $table->string('default_service', 12);
            $table->date('business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'branch_id'], 'branch_pos_settings_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_restaurant_pos_settings');
    }
};
