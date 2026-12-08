<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('workflow_id')->index();
            $table->unsignedInteger('step_order');
            $table->unsignedBigInteger('approver_role_id')->nullable();
            $table->timestamps();
            $table->unique(['workflow_id', 'step_order'], 'approval_workflow_step_unique');
            $table->unsignedBigInteger('approver_user_id')->nullable()->index('approval_step_approver_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflow_steps');
    }
};
