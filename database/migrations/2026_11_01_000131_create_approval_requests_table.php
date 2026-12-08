<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('workflow_id')->index();
            $table->string('subject_table', 100);
            $table->string('subject_id', 100);
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->enum('approval_status', ['Approved', 'Pending', 'Rejected', 'Cancelled'])->default('Pending');
            $table->unsignedInteger('current_step')->default(1);
            $table->boolean('desired_active')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'subject_table', 'subject_id'], 'approval_subject_unique');
            $table->index(['business_id', 'approval_status', 'created_at'], 'approval_queue_index');
            $table->string('action_key', 100)->nullable()->index();
            $table->longText('document_snapshot')->nullable();
            $table->longText('step_snapshot')->nullable();
            $table->string('execution_status', 24)->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->unsignedBigInteger('workflow_version_id')->nullable()->index();
            $table->unsignedBigInteger('current_assignee_id')->nullable();
            $table->unsignedInteger('sla_hours')->default(0);
            $table->timestamp('step_due_at')->nullable();
            $table->index(['business_id', 'current_assignee_id', 'approval_status'], 'approval_assignee_idx');
            $table->index(['approval_status', 'step_due_at'], 'approval_due_idx');
            $table->text('execution_branch_dates')->nullable();
            $table->string('submission_permission', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
