<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->unsignedBigInteger('order_id');
            $table->string('tran_id', 100)->unique();
            $table->string('status', 30)->default('initiated');
            $table->decimal('amount', 16, 2);
            $table->string('val_id')->nullable();
            $table->decimal('fee', 16, 2)->default(0);
            $table->timestamp('settled_at')->nullable();
            $table->text('response')->nullable();
            $table->erpCommonColumns();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('gateway_payments');
        Schema::table('gateway_payments', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('gateway_payments'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('gateway_payments', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_payments');
    }
};
