<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('business_notification_deliveries')||!Schema::hasTable('business_notification_operations'))throw new RuntimeException('Install and migrate notification Phases 1 and 2 first.');
        if(!Schema::hasTable('business_mobile_push_devices'))Schema::create('business_mobile_push_devices',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('business_user_id');$t->string('token_hash',64)->unique();$t->text('encrypted_token');$t->string('platform',12);$t->string('session_hash',64)->index();$t->timestamp('registered_at');$t->timestamp('expires_at');$t->timestamp('revoked_at')->nullable();$t->timestamps();$t->index(['business_id','business_user_id','revoked_at'],'mobile_push_recipient_idx');
        });
    }
    public function down(): void {throw new RuntimeException('Restore a verified database backup for rollback; notification device history is retained.');}
};
