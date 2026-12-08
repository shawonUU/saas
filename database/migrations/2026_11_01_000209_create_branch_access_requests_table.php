<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_access_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->index();
            $table->foreignId('target_user_id')->constrained('business_users');
            $table->foreignId('requested_by');
            $table->text('before_data');
            $table->text('after_data');
            $table->unsignedBigInteger('pending_key')->nullable();
            $table->unique(['business_id', 'pending_key']);
            $table->string('approval_status', 20)->default('Pending');
            $table->foreignId('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->date('business_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_access_requests');
    }
};
