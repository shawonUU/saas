<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders');
            $table->decimal('amount', 16, 2);
            $table->decimal('refunded', 16, 2)->default(0);
            $table->string('reason')->nullable();
            $table->erpCommonColumns();
            $table->string('posting_status', 24)->nullable()->index();
            $table->date('posting_business_date')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->longText('approval_input')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->uuid('request_key')->nullable();
            $table->unique(['business_id', 'request_key'], 'sale_return_request_unique');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->index(['business_id', 'branch_id']);
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses');
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('returns');
        Schema::table('returns', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('returns'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('returns', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('returns');
    }
};
