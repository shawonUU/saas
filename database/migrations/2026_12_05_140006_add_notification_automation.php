<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('business_notification_rules'))throw new RuntimeException('Migrate notification phases 1–5 first.');
        if(!Schema::hasTable('business_notification_automation'))Schema::create('business_notification_automation',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id')->unique();$t->boolean('daily')->default(false);$t->boolean('weekly')->default(false);$t->boolean('reminder')->default(false);$t->string('timezone',64)->default('Asia/Dhaka');$t->string('run_time',5)->default('09:00');$t->unsignedTinyInteger('weekday')->default(1);$t->unsignedSmallInteger('min_age_hours')->default(24);$t->unsignedSmallInteger('retention_days')->default(0);$t->date('last_daily')->nullable();$t->date('last_weekly')->nullable();$t->date('last_reminder')->nullable();$t->string('revision',36);$t->unsignedBigInteger('updated_by');$t->timestamps();
        });
        if(!Schema::hasTable('business_notification_health'))Schema::create('business_notification_health',function(Blueprint $t){$t->string('component',32)->primary();$t->timestamp('last_started_at')->nullable();$t->timestamp('last_success_at')->nullable();$t->timestamp('last_error_at')->nullable();});
        if(!Schema::hasColumn('business_notification_deliveries','provider_sid'))Schema::table('business_notification_deliveries',function(Blueprint $t){
            $t->string('provider_sid',34)->nullable()->unique();$t->string('provider_status',24)->nullable();$t->unsignedInteger('provider_error_code')->nullable();$t->timestamp('provider_checked_at')->nullable();$t->timestamp('provider_next_check_at')->nullable()->index();$t->timestamp('retired_at')->nullable();$t->index(['business_id','status','updated_at'],'notice_retention_idx');
        });
    }
    public function down(): void {throw new RuntimeException('Restore verified database backup for rollback.');}
};
