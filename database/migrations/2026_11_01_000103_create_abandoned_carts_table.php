<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abandoned_carts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->uuid('cart_key');
            $table->string('customer_name')->nullable();
            $table->string('customer_phone')->nullable();
            $table->json('items');
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->string('status', 20)->default('abandoned');
            $table->unique(['business_id', 'cart_key']);
            $table->erpCommonColumns();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('abandoned_carts');
        Schema::table('abandoned_carts', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('abandoned_carts'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('abandoned_carts', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('abandoned_carts');
    }
};
