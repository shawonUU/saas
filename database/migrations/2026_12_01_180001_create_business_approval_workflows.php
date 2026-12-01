<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('approval_workflows',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id')->index();$t->string('scope_key',80);
            $t->unsignedBigInteger('module_id');$t->unsignedBigInteger('menu_id')->nullable();$t->unsignedBigInteger('child_menu_id')->nullable();
            $t->string('name',160);$t->boolean('is_enabled')->default(false);$t->text('description')->nullable();
            $t->timestamps();$t->unique(['business_id','scope_key'],'approval_business_scope_unique');
        });
        Schema::create('approval_workflow_steps',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id')->index();$t->unsignedBigInteger('workflow_id')->index();$t->unsignedTinyInteger('step_order');
            $t->unsignedBigInteger('approver_role_id')->nullable();$t->timestamps();
            $t->unique(['workflow_id','step_order'],'approval_workflow_step_unique');
        });
        Schema::create('approval_requests',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id')->index();$t->unsignedBigInteger('workflow_id')->index();
            $t->string('subject_table',100);$t->string('subject_id',100);$t->unsignedBigInteger('requested_by')->nullable();
            $t->enum('approval_status',['Approved','Pending','Rejected','Cancelled'])->default('Pending');
            $t->unsignedTinyInteger('current_step')->default(1);$t->boolean('desired_active')->nullable();$t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();$t->timestamps();
            $t->unique(['business_id','subject_table','subject_id'],'approval_subject_unique');
            $t->index(['business_id','approval_status','created_at'],'approval_queue_index');
        });
        Schema::create('approval_decisions',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id')->index();$t->unsignedBigInteger('approval_request_id')->index();
            $t->unsignedBigInteger('actor_id');$t->unsignedTinyInteger('step_order');$t->enum('decision',['Approved','Rejected','Cancelled']);
            $t->text('comment')->nullable();$t->timestamps();
        });
    }
    public function down(): void
    {
        foreach(['approval_decisions','approval_requests','approval_workflow_steps','approval_workflows'] as $table) Schema::dropIfExists($table);
    }
};
