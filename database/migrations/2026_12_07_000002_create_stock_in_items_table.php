<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_in_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->foreignId('stock_in_receipt_id')->constrained('stock_in_receipts');
            $table->foreignId('variant_id')->constrained('variants');
            $table->decimal('quantity', 16, 3);
            $table->decimal('unit_cost', 16, 2);
            $table->decimal('total', 16, 2);
            $table->unique(['stock_in_receipt_id', 'variant_id']);
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_in_items');
    }
};
