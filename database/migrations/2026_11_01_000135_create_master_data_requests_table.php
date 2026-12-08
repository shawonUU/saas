<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_data_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('master_slug', 40);
            $table->unsignedBigInteger('record_id');
            $table->string('operation', 12);
            $table->unsignedBigInteger('requested_by');
            $table->longText('before_data');
            $table->longText('after_data');
            $table->string('target_hash', 64);
            $table->string('pending_key', 100)->nullable();
            $table->string('approval_status', 20)->default('Pending');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'pending_key'], 'master_data_pending_unique');
            $table->index(['business_id', 'master_slug', 'record_id', 'approval_status'], 'master_data_record_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_data_requests');
    }
};
