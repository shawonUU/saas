<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('notifications','approval_event_id')||!Schema::hasTable('business_notification_deliveries'))throw new RuntimeException('Install and migrate notification Phase 1 first.');
        if(!Schema::hasTable('business_notification_operations'))Schema::create('business_notification_operations',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id');$t->string('event_type',70);$t->unsignedBigInteger('source_id');$t->string('occurrence',40)->default('once');
            $t->unsignedBigInteger('branch_id')->nullable();$t->unsignedBigInteger('other_branch_id')->nullable();$t->string('document_label',100)->nullable();$t->timestamp('source_at');$t->timestamp('processed_at')->nullable();$t->timestamp('retry_at')->nullable();$t->timestamps();
            $t->unique(['business_id','event_type','source_id','occurrence'],'notice_operation_unique');$t->index(['event_type','source_id','occurrence'],'notice_operation_source_idx');$t->index(['processed_at','retry_at','id'],'notice_operation_ready_idx');
        });
        if(!Schema::hasColumn('notifications','operation_event_id'))Schema::table('notifications',fn(Blueprint $t)=>$t->unsignedBigInteger('operation_event_id')->nullable()->index());
        if(!Schema::hasTable('business_notification_scan_state'))Schema::create('business_notification_scan_state',function(Blueprint $t){$t->unsignedBigInteger('id')->primary();$t->timestamp('activated_at');});
        // Do not replay historical sales, receipts or kitchen events on upgrade.
        DB::table('business_notification_scan_state')->insertOrIgnore(['id'=>1,'activated_at'=>now()]);
    }
    public function down(): void {throw new RuntimeException('Notification history is retained; restore coordinated backups.');}
};
