<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('authority_notification_events'))throw new RuntimeException('Install notification phases 1–7 first.');
        foreach(['sales_report','stock_report','finance_report'] as $key)if(!Schema::hasColumn('business_notification_automation',$key))Schema::table('business_notification_automation',function(Blueprint $t)use($key){$t->boolean($key)->default(false);$t->date('last_'.$key)->nullable();});
        if(!Schema::hasTable('customer_order_notifications'))Schema::create('customer_order_notifications',function(Blueprint $t){$t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('customer_id');$t->unsignedBigInteger('order_id');$t->unsignedBigInteger('source_id');$t->index(['business_id','customer_id','order_id','event_type','source_id'],'customer_notice_source_idx');$t->string('event_key',64)->unique();$t->string('event_type',45);$t->timestamp('read_at')->nullable();$t->timestamp('created_at');$t->index(['business_id','customer_id','read_at','id'],'customer_notice_inbox_idx');});
        if(!Schema::hasTable('customer_notification_scan'))Schema::create('customer_notification_scan',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();$t->timestamp('activated_at');});
        DB::table('customer_notification_scan')->insertOrIgnore(['id'=>1,'activated_at'=>now()]);
        if(!Schema::hasTable('notification_phone_suppressions'))Schema::create('notification_phone_suppressions',function(Blueprint $t){$t->id();$t->string('channel',12);$t->string('phone_hash',64);$t->timestamp('blocked_at');$t->timestamp('released_at')->nullable();$t->unique(['channel','phone_hash'],'notice_phone_block_unique');});
        if(!Schema::hasTable('notification_phone_stop_receipts'))Schema::create('notification_phone_stop_receipts',function(Blueprint $t){$t->string('message_sid',34)->primary();$t->timestamp('received_at');});
    }
    public function down(): void {throw new RuntimeException('Restore the matching verified database backup.');}
};
