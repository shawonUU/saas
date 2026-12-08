<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->string('reference_no');
            $table->text('description');
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->unique(['business_id', 'reference_no']);
            $table->erpCommonColumns();
            $table->string('voucher_type', 2)->default('JV');
            $table->string('posting_status', 24)->nullable()->index();
            $table->timestamp('posted_at')->nullable();
            $table->date('posting_business_date')->nullable();
            $table->uuid('request_key')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->unique(['business_id', 'request_key'], 'finance_manual_journals_req_unique');
            $table->longText('draft_lines')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('manual_journals');
        Schema::table('manual_journals', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('manual_journals'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('manual_journals', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_journals');
    }
};
