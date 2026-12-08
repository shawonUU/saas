<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('food_variant_id')->constrained('variants');
            $table->foreignId('ingredient_variant_id')->constrained('variants');
            $table->decimal('quantity', 16, 3);
            $table->unique(['business_id', 'food_variant_id', 'ingredient_variant_id'], 'recipe_item_unique');
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_items');
    }
};
