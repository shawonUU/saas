<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_sub_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('category_id')->constrained('config_categories')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->index(['business_id', 'category_id']);
            $table->erpCommonColumns();
            $table->index(['business_id', 'name']);
            $table->index(['business_id', 'is_active']);
            $table->string('name_bn')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('config_sub_categories');
    }
};
