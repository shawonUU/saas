<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->string('direction', 30);
            $table->decimal('amount', 16, 2);
            $table->string('reference_no');
            $table->erpCommonColumns();
            $table->string('posting_status', 24)->nullable()->index();
            $table->timestamp('posted_at')->nullable();
            $table->date('posting_business_date')->nullable();
            $table->uuid('request_key')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->unique(['business_id', 'request_key'], 'finance_cash_transfers_req_unique');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('cash_transfers');
        Schema::table('cash_transfers', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('cash_transfers'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('cash_transfers', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transfers');
    }
};
