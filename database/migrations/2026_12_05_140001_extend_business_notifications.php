<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('notifications')||!Schema::hasTable('approval_events'))throw new RuntimeException('Run the existing notification and approval migrations first.');
        if(!Schema::hasColumn('notifications','business_id'))Schema::table('notifications',function(Blueprint $t){$t->unsignedBigInteger('business_id')->nullable()->index();$t->string('event_key',64)->nullable();$t->unique(['business_id','notifiable_type','notifiable_id','event_key'],'business_notice_event_unique');$t->unsignedBigInteger('approval_event_id')->nullable()->unique();$t->unsignedBigInteger('approval_request_id')->nullable()->index();$t->string('category',32)->nullable();});
        if(!Schema::hasColumn('approval_events','notification_synced_at'))Schema::table('approval_events',function(Blueprint $t){$t->timestamp('notification_synced_at')->nullable()->index();$t->boolean('notification_delivery_requested')->default(false);$t->timestamp('notification_retry_at')->nullable();});
        if(!Schema::hasTable('business_notification_preferences'))Schema::create('business_notification_preferences',function(Blueprint $t){$t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('business_user_id');$t->boolean('web_push')->default(false);$t->boolean('email')->default(false);$t->timestamps();$t->unique(['business_id','business_user_id'],'notice_preferences_user_unique');});
        if(!Schema::hasTable('business_push_subscriptions'))Schema::create('business_push_subscriptions',function(Blueprint $t){$t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('business_user_id');$t->string('endpoint_hash',64)->unique();$t->string('session_hash',64)->index();$t->text('encrypted_subscription');$t->timestamp('expires_at');$t->timestamp('revoked_at')->nullable();$t->timestamps();$t->index(['business_id','business_user_id','revoked_at'],'notice_push_user_idx');});
        if(!Schema::hasTable('business_notification_deliveries'))Schema::create('business_notification_deliveries',function(Blueprint $t){$t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('business_user_id');$t->uuid('notification_id');$t->string('channel',24);$t->unsignedBigInteger('target_id')->default(0);$t->string('status',20)->default('queued');$t->unsignedSmallInteger('attempts')->default(0);$t->timestamp('available_at');$t->timestamp('claimed_at')->nullable();$t->string('claim_token',64)->nullable();$t->timestamp('accepted_at')->nullable();$t->string('failure_code',100)->nullable();$t->timestamps();$t->unique(['notification_id','channel','target_id'],'notice_delivery_unique');$t->index(['status','available_at'],'notice_delivery_ready_idx');$t->index(['business_id','business_user_id'],'notice_delivery_user_idx');});
    }
    public function down(): void {throw new RuntimeException('Notification history is retained; restore the verified database backup for rollback.');}
};
