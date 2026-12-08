<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->erpCommonColumns();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->boolean('is_super_admin')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_users');
    }
};
