<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_user_permissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('authority_user_id');
            $table->unsignedBigInteger('permission_id');
            $table->boolean('allowed')->default(false);
            $table->unique(['authority_user_id', 'permission_id'], 'authority_user_extra_unique');
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_user_permissions');
    }
};
