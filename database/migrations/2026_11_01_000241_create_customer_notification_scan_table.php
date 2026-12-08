<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_notification_scan', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('activated_at');
        });

        DB::table('customer_notification_scan')->insertOrIgnore(['id' => 1, 'activated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notification_scan');
    }
};
