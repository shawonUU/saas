<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_currencies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->string('currency_code', 3);
            $table->string('symbol', 20);
            $table->decimal('exchange_rate', 16, 6)->default(1);
            $table->boolean('is_default')->default(false);
            $table->index(['business_id', 'currency_code']);
            $table->erpCommonColumns();
            $table->index(['business_id', 'name']);
            $table->index(['business_id', 'is_active']);
            $table->string('name_bn')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('config_currencies');
    }
};
