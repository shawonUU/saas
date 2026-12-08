<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_order_notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('source_id');
            $table->index(['business_id', 'customer_id', 'order_id', 'event_type', 'source_id'], 'customer_notice_source_idx');
            $table->string('event_key', 64)->unique();
            $table->string('event_type', 45);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['business_id', 'customer_id', 'read_at', 'id'], 'customer_notice_inbox_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_order_notifications');
    }
};
