<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_shipping_methods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('charge', 14, 2)->default(0);
            $table->unsignedInteger('estimated_days')->nullable();
            $table->text('description')->nullable();
            $table->erpCommonColumns();
            $table->index(['business_id', 'name']);
            $table->index(['business_id', 'is_active']);
            $table->string('name_bn')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('config_shipping_methods');
    }
};
