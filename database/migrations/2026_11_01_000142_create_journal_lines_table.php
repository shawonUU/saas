<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts');
            $table->decimal('debit', 16, 2)->default(0);
            $table->decimal('credit', 16, 2)->default(0);
            $table->index(['business_id', 'account_id']);
            $table->erpCommonColumns();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('journal_lines');
        Schema::table('journal_lines', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('journal_lines'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('journal_lines', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
    }
};
