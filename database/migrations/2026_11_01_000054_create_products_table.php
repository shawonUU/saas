<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable();
            $table->unsignedBigInteger('sub_category_id')->nullable()->index();
            $table->foreignId('brand_id')->nullable();
            $table->foreignId('unit_id')->nullable();
            $table->string('name');
            $table->string('sku');
            $table->string('barcode', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('image_url')->nullable();
            $table->decimal('price', 16, 2)->default(0);
            $table->decimal('compare_at_price', 16, 2)->nullable();
            $table->decimal('cost', 16, 2)->default(0);
            $table->boolean('track_stock')->default(true);
            $table->unique(['business_id', 'sku']);
            $table->index(['business_id', 'is_active']);
            $table->erpCommonColumns();
            $table->json('specifications')->nullable();
            $table->unique(['business_id', 'barcode'], 'products_business_barcode_unique');
            $table->boolean('is_ingredient')->default(false);
            $table->index(['business_id', 'is_ingredient']);
            $table->string('name_bn')->nullable();
            $table->unsignedBigInteger('kitchen_station_id')->nullable();
            $table->index(['business_id', 'kitchen_station_id'], 'products_kitchen_station_idx');
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('products');
        Schema::table('products', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('products'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('products', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
