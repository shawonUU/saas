<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('reference_type', 20);
            $table->unsignedBigInteger('reference_id');
            $table->string('method', 24);
            $table->enum('direction', ['in', 'out']);
            $table->decimal('amount', 16, 2);
            $table->string('reference_no')->nullable();
            $table->index(['business_id', 'reference_type', 'reference_id']);
            $table->erpCommonColumns();
            $table->uuid('request_key')->nullable();
            $table->unsignedBigInteger('configuration_method_id')->nullable();
            $table->unique(['business_id', 'request_key'], 'payments_business_request_unique');
            $table->index(['business_id', 'configuration_method_id'], 'payments_config_method_idx');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
            $table->date('branch_business_date')->nullable();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('payments');
        Schema::table('payments', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('payments'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('payments', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
