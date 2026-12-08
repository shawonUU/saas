<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_notification_scan', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('activated_at');
            $table->unsignedBigInteger('cursor')->default(0);
            $table->timestamp('last_success_at')->nullable();
        });

        DB::table('authority_notification_scan')->insertOrIgnore(['id' => 1, 'activated_at' => now(), 'cursor' => 0]);
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_notification_scan');
    }
};
