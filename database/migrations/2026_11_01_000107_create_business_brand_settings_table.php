<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_brand_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained('businesses')->cascadeOnDelete();
            $table->string('favicon')->nullable();
            $table->string('banner')->nullable();
            $table->string('secondary_banner')->nullable();
            $table->string('primary_color', 7)->default('#5145e5');
            $table->string('tagline', 255)->nullable();
            $table->text('about')->nullable();
            $table->erpCommonColumns();
        });

        // Preserve the existing ERP macro's standardized schema on a fresh installation.
        $existing = Schema::getColumnListing('business_brand_settings');
        Schema::table('business_brand_settings', function (Blueprint $table) use ($existing): void {
            $table->erpCommonColumns($existing, true);
        });
        $codeColumn = collect(Schema::getColumns('business_brand_settings'))->firstWhere('name', 'code');
        if ($codeColumn && $codeColumn['nullable']) {
            Schema::table('business_brand_settings', fn (Blueprint $table) => $table->string('code')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_brand_settings');
    }
};
