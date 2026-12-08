<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_notification_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->string('kind', 50);
            $table->string('event_key', 64)->unique();
            $table->unsignedBigInteger('campaign_id')->nullable()->index();
            $table->string('title', 110);
            $table->string('title_bn', 110);
            $table->string('message', 250);
            $table->string('message_bn', 250);
            $table->unsignedTinyInteger('priority')->default(0);
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->timestamp('subscription_end')->nullable();
            $table->boolean('owner_pending')->default(false);
            $table->timestamp('owner_synced_at')->nullable();
            $table->timestamp('retry_at')->nullable();
            $table->string('owner_result', 20)->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['owner_pending', 'owner_synced_at', 'id'], 'auth_notice_pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_notification_events');
    }
};
