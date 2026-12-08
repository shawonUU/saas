<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('size_id')->nullable();
            $table->foreignId('color_id')->nullable();
            $table->string('sku');
            $table->string('barcode', 100)->nullable();
            $table->decimal('price', 16, 2);
            $table->decimal('cost', 16, 2)->default(0);
            $table->decimal('stock', 16, 3)->default(0);
            $table->unique(['business_id', 'sku']);
            $table->index(['business_id', 'product_id']);
            $table->erpCommonColumns();
            $table->string('image_path')->nullable();
            $table->unique(['business_id', 'barcode'], 'variants_business_barcode_unique');
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('variants');
        Schema::table('variants', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('variants'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('variants', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('variants');
    }
};
