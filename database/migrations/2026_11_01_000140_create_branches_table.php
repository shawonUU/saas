<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->string('code', 30);
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('address', 1000)->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_default')->default(false);
            $table->unsignedTinyInteger('default_key')->nullable();
            $table->unique(['business_id', 'code']);
            $table->unique(['business_id', 'default_key']);
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
