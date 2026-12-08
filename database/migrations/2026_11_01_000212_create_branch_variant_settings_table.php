<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_variant_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('variant_id')->constrained('variants');
            $table->boolean('is_available')->default(true);
            $table->decimal('selling_price', 12, 2)->nullable();
            $table->date('business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'branch_id', 'variant_id'], 'branch_variant_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_variant_settings');
    }
};
