<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('business_notification_phone_consents')||!Schema::hasTable('business_notification_operations'))throw new RuntimeException('Install and migrate notification phases 1–4 first.');
        if(!Schema::hasTable('business_notification_rules'))Schema::create('business_notification_rules',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id');$t->string('event_type',96);$t->boolean('enabled')->default(true);$t->string('recipient_mode',16)->default('default');$t->json('channels');$t->json('recipient_user_ids')->nullable();$t->unsignedTinyInteger('priority')->default(0);$t->string('title',100)->nullable();$t->string('title_bn',100)->nullable();$t->string('message',180)->nullable();$t->string('message_bn',180)->nullable();$t->unsignedBigInteger('updated_by');$t->timestamps();$t->unique(['business_id','event_type'],'notice_rule_unique');
        });
        if(!Schema::hasTable('business_notification_event_mutes'))Schema::create('business_notification_event_mutes',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('business_user_id');$t->string('event_type',96);$t->timestamps();$t->unique(['business_id','business_user_id','event_type'],'notice_mute_unique');
        });
        if(!Schema::hasColumn('business_notification_deliveries','priority'))Schema::table('business_notification_deliveries',function(Blueprint $t){$t->unsignedTinyInteger('priority')->default(0);$t->index(['status','priority','id'],'notice_delivery_priority_idx');});
    }
    public function down(): void {throw new RuntimeException('Restore a verified database backup for rollback.');}
};
