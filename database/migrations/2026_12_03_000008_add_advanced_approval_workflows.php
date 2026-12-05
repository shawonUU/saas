<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('catalog_change_requests'))throw new RuntimeException('Complete Phase 5B-2 first.');
        // Validate historical snapshots before changing schema. Never infer a past chain from today's workflow.
        DB::table('approval_requests')->whereNotNull('action_key')->where('approval_status','Pending')->orderBy('id')->chunkById(200,function($rows){foreach($rows as $r){$ids=json_decode((string)$r->step_snapshot,true);if(!is_array($ids)||!isset($ids[(int)$r->current_step-1])||(int)$ids[(int)$r->current_step-1]<1)throw new RuntimeException('Invalid pending step snapshot #'.$r->id);}});
        if(!Schema::hasColumn('approval_workflows','action_key'))Schema::table('approval_workflows',function(Blueprint $t){
            $t->string('action_key',100)->nullable();$t->unsignedInteger('priority')->default(100);$t->text('conditions')->nullable();$t->unsignedInteger('sla_hours')->default(0);$t->unsignedInteger('version_no')->default(1);
            $t->index(['business_id','action_key','is_enabled'],'approval_action_policy_idx');
        });
        if(!Schema::hasTable('approval_workflow_versions'))Schema::create('approval_workflow_versions',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id')->index();$t->unsignedBigInteger('workflow_id');$t->unsignedInteger('version_no');$t->longText('snapshot');$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->unique(['business_id','workflow_id','version_no'],'approval_workflow_version_unique');
        });
        if(!Schema::hasColumn('approval_requests','workflow_version_id'))Schema::table('approval_requests',function(Blueprint $t){
            $t->unsignedBigInteger('workflow_version_id')->nullable()->index();$t->unsignedBigInteger('current_assignee_id')->nullable();$t->unsignedInteger('sla_hours')->default(0);$t->timestamp('step_due_at')->nullable();
            $t->index(['business_id','current_assignee_id','approval_status'],'approval_assignee_idx');$t->index(['approval_status','step_due_at'],'approval_due_idx');
        });
        if(!Schema::hasTable('approval_task_reassignments'))Schema::create('approval_task_reassignments',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id')->index();$t->unsignedBigInteger('approval_request_id')->index();$t->unsignedInteger('step_order');$t->unsignedBigInteger('from_user_id');$t->unsignedBigInteger('to_user_id');$t->unsignedBigInteger('assigned_by');$t->text('reason');$t->timestamps();
        });
        if(!Schema::hasTable('approval_events'))Schema::create('approval_events',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id')->index();$t->unsignedBigInteger('approval_request_id')->index();$t->unsignedBigInteger('recipient_id');$t->string('event_type',32);$t->string('event_key',64);$t->unsignedInteger('step_order');$t->timestamp('read_at')->nullable();$t->timestamps();
            $t->unique(['business_id','event_key'],'approval_event_unique');$t->index(['business_id','recipient_id','read_at'],'approval_event_recipient_idx');
        });
        DB::table('approval_workflows')->orderBy('id')->chunkById(200,function($rows){foreach($rows as $r){$steps=DB::table('approval_workflow_steps')->where('business_id',$r->business_id)->where('workflow_id',$r->id)->orderBy('step_order')->get()->map(fn($s)=>['user_id'=>$s->approver_user_id,'role_id'=>$s->approver_role_id])->all();DB::table('approval_workflow_versions')->insertOrIgnore(['business_id'=>$r->business_id,'workflow_id'=>$r->id,'version_no'=>$r->version_no,'snapshot'=>json_encode(['workflow'=>(array)$r,'steps'=>$steps],JSON_THROW_ON_ERROR),'created_by'=>null,'created_at'=>now(),'updated_at'=>now()]);}});
        DB::table('approval_requests')->whereNotNull('action_key')->where('approval_status','Pending')->whereNull('current_assignee_id')->orderBy('id')->chunkById(200,function($rows){foreach($rows as $r){$ids=json_decode((string)$r->step_snapshot,true,512,JSON_THROW_ON_ERROR);DB::table('approval_requests')->where('id',$r->id)->update(['current_assignee_id'=>(int)$ids[(int)$r->current_step-1]]);}});
    }
    public function down(): void {throw new RuntimeException('Approval history is immutable. Restore verified source and database backups for rollback.');}
};
