<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('scope', 24);
            $table->string('operation', 12);
            $table->unsignedBigInteger('record_id')->nullable();
            $table->unsignedBigInteger('requested_by');
            $table->longText('before_data');
            $table->longText('after_data');
            $table->string('target_hash', 64);
            $table->string('pending_key', 120)->nullable();
            $table->string('approval_status', 20)->default('Pending');
            $table->string('posting_status', 20)->default('not_posted');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->date('posting_business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'pending_key'], 'catalog_pending_unique');
            $table->index(['business_id', 'scope', 'record_id', 'approval_status'], 'catalog_target_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_change_requests');
    }
};
