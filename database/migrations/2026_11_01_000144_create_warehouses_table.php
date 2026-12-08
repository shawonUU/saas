<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->string('name');
            $table->string('code', 30);
            $table->boolean('is_default')->default(false);
            $table->unique(['business_id', 'code']);
            $table->erpCommonColumns();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('warehouses');
        Schema::table('warehouses', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
