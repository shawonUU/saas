<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->string('quote_no');
            $table->string('customer_name');
            $table->string('customer_phone')->nullable();
            $table->string('status', 20)->default('open');
            $table->decimal('total', 16, 2);
            $table->date('valid_until')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unique(['business_id', 'quote_no']);
            $table->erpCommonColumns();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('quotations');
        Schema::table('quotations', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('quotations'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('quotations', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
