<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_scan_state', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->timestamp('activated_at');
        });

        DB::table('business_notification_scan_state')->insertOrIgnore(['id' => 1, 'activated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_scan_state');
    }
};
