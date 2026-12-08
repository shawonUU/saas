<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->string('transfer_no');
            $table->foreignId('from_warehouse_id')->constrained('warehouses');
            $table->foreignId('to_warehouse_id')->constrained('warehouses');
            $table->string('note')->nullable();
            $table->unique(['business_id', 'transfer_no']);
            $table->erpCommonColumns();
            $table->string('posting_status', 24)->nullable()->index();
            $table->timestamp('posted_at')->nullable();
            $table->uuid('request_key')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->unique(['business_id', 'request_key'], 'transfer_document_request_unique');
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('stock_transfers');
        Schema::table('stock_transfers', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('stock_transfers'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('stock_transfers', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};
