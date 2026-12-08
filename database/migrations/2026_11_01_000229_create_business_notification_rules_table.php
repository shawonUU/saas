<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_notification_rules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->string('event_type', 96);
            $table->boolean('enabled')->default(true);
            $table->string('recipient_mode', 16)->default('default');
            $table->json('channels');
            $table->json('recipient_user_ids')->nullable();
            $table->unsignedTinyInteger('priority')->default(0);
            $table->string('title', 100)->nullable();
            $table->string('title_bn', 100)->nullable();
            $table->string('message', 180)->nullable();
            $table->string('message_bn', 180)->nullable();
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
            $table->unique(['business_id', 'event_type'], 'notice_rule_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_notification_rules');
    }
};
