<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->string('method_type', 20);
            $table->text('details')->nullable();
            $table->erpCommonColumns();
            $table->index(['business_id', 'name']);
            $table->index(['business_id', 'is_active']);
            $table->string('name_bn')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('config_payment_methods');
    }
};
