<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->enum('type', ['asset', 'liability', 'equity', 'income', 'expense']);
            $table->boolean('is_system')->default(false);
            $table->unique(['business_id', 'code']);
            $table->erpCommonColumns();
            $table->string('name_bn')->nullable();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('accounts');
        Schema::table('accounts', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
