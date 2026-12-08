<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_shipments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->unsignedBigInteger('order_id');
            $table->string('provider', 30)->default('pathao');
            $table->string('consignment_id')->nullable();
            $table->string('status', 50)->default('pending');
            $table->string('request_id', 90)->nullable();
            $table->text('response')->nullable();
            $table->unique(['business_id', 'order_id', 'provider']);
            $table->erpCommonColumns();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('courier_shipments');
        Schema::table('courier_shipments', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('courier_shipments'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('courier_shipments', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_shipments');
    }
};
