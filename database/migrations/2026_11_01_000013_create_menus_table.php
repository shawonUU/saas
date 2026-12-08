<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('module_id');
            $table->string('name');
            $table->string('name_bn')->nullable();
            $table->string('slug');
            $table->string('route')->nullable();
            $table->string('permission')->nullable();
            $table->string('icon')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->unique(['module_id', 'slug']);
            $table->index(['module_id', 'sort_order']);
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menus');
    }
};
