<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('code');
            $table->enum('type', ['fixed', 'percent']);
            $table->decimal('value', 16, 2);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unique(['business_id', 'code']);
            $table->erpCommonColumns();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('discounts');
        Schema::table('discounts', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discounts');
    }
};
