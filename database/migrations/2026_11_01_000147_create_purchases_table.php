<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable();
            $table->string('purchase_no');
            $table->decimal('total', 16, 2);
            $table->decimal('paid', 16, 2)->default(0);
            $table->string('notes')->nullable();
            $table->unique(['business_id', 'purchase_no']);
            $table->erpCommonColumns();
            $table->string('posting_status', 24)->nullable()->index();
            $table->timestamp('posted_at')->nullable();
            $table->uuid('request_key')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->unsignedBigInteger('purchase_order_id')->nullable()->index();
            $table->decimal('requested_payment', 16, 2)->default(0);
            $table->string('requested_payment_method', 20)->default('cash');
            $table->unique(['business_id', 'request_key'], 'grn_document_request_unique');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('purchases');
        Schema::table('purchases', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('purchases'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('purchases', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
