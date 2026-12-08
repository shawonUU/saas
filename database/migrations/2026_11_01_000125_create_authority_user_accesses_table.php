<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_user_accesses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('authority_user_id');
            $table->string('scope_type', 12);
            $table->unsignedBigInteger('scope_id');
            $table->tinyInteger('can_view')->nullable();
            $table->tinyInteger('can_create')->nullable();
            $table->tinyInteger('can_update')->nullable();
            $table->tinyInteger('can_delete')->nullable();
            $table->unique(['authority_user_id', 'scope_type', 'scope_id'], 'authority_user_scope_unique');
            $table->erpCommonColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_user_accesses');
    }
};
