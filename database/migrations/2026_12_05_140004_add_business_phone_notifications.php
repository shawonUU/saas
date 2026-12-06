<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('business_mobile_push_devices')||!Schema::hasTable('business_notification_deliveries'))throw new RuntimeException('Install and migrate notification phases 1–3 first.');
        if(!Schema::hasTable('business_notification_phones'))Schema::create('business_notification_phones',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('business_user_id');$t->text('encrypted_phone')->nullable();$t->timestamp('verified_at')->nullable();$t->timestamp('expires_at')->nullable();$t->text('pending_phone')->nullable();$t->string('pending_nonce',36)->nullable();$t->string('pending_sid',34)->nullable();$t->string('pending_session',64)->nullable();$t->timestamp('pending_expires_at')->nullable();$t->timestamp('last_start_at')->nullable();$t->unsignedSmallInteger('pending_attempts')->default(0);$t->boolean('checking')->default(false);$t->timestamps();$t->unique(['business_id','business_user_id'],'notice_phone_user_unique');
        });
        if(!Schema::hasTable('business_notification_phone_consents'))Schema::create('business_notification_phone_consents',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('business_user_id');$t->unsignedBigInteger('phone_id');$t->string('channel',24);$t->timestamp('consented_at');$t->timestamp('revoked_at')->nullable();$t->timestamps();$t->index(['business_id','business_user_id','channel','revoked_at'],'notice_phone_consent_idx');
        });
        if(!Schema::hasTable('business_notification_phone_budgets'))Schema::create('business_notification_phone_budgets',function(Blueprint $t){$t->string('bucket',64);$t->date('utc_day');$t->unsignedInteger('used')->default(0);$t->primary(['bucket','utc_day']);});
    }
    public function down(): void {throw new RuntimeException('Restore a verified database backup for rollback.');}
};
