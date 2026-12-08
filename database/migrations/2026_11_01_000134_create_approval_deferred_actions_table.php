<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_deferred_actions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('approval_request_id')->nullable()->unique();
            $table->unsignedBigInteger('requested_by')->index();
            $table->string('route_name', 200);
            $table->string('http_method', 8);
            $table->string('action_type', 12);
            $table->uuid('request_key')->nullable();
            $table->boolean('is_json')->default(false);
            $table->boolean('expects_json')->default(false);
            $table->text('route_parameters');
            $table->longText('encrypted_payload');
            $table->longText('encrypted_files')->nullable();
            $table->enum('approval_status', ['Pending', 'Approved', 'Rejected', 'Cancelled'])->default('Pending');
            $table->timestamp('executed_at')->nullable();
            $table->text('execution_note')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'approval_status', 'created_at'], 'approval_deferred_business_status_idx');
            $table->unique(['business_id', 'route_name', 'request_key'], 'approval_deferred_request_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_deferred_actions');
    }
};
