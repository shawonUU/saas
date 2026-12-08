<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_notification_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->unsignedBigInteger('created_by');
            $table->string('scope', 12);
            $table->string('title', 110);
            $table->string('title_bn', 110);
            $table->string('message', 250);
            $table->string('message_bn', 250);
            $table->unsignedTinyInteger('priority')->default(0);
            $table->unsignedInteger('target_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_notification_campaigns');
    }
};
