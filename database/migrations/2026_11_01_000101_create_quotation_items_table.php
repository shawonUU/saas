<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->foreignId('quotation_id')->constrained('quotations')->cascadeOnDelete();
            $table->unsignedBigInteger('variant_id');
            $table->decimal('quantity', 16, 3);
            $table->decimal('price', 16, 2);
            $table->decimal('total', 16, 2);
            $table->erpCommonColumns();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('quotation_items');
        Schema::table('quotation_items', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('quotation_items'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('quotation_items', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_items');
    }
};
