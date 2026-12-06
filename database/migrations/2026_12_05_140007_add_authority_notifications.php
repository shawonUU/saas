<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('business_notification_automation'))throw new RuntimeException('Migrate phases 1–6 first.');
        if(!Schema::hasTable('authority_notification_channels'))Schema::create('authority_notification_channels',function(Blueprint $t){$t->id();$t->unsignedBigInteger('business_id')->unique();$t->text('channels');$t->unsignedBigInteger('updated_by');$t->timestamps();});
        if(!Schema::hasTable('authority_notification_templates'))Schema::create('authority_notification_templates',function(Blueprint $t){$t->id();$t->string('kind',50)->unique();$t->string('title',110);$t->string('title_bn',110);$t->string('message',250);$t->string('message_bn',250);$t->unsignedBigInteger('updated_by');$t->timestamps();});
        if(!Schema::hasTable('authority_notification_campaigns'))Schema::create('authority_notification_campaigns',function(Blueprint $t){$t->id();$t->uuid('request_key')->unique();$t->unsignedBigInteger('created_by');$t->string('scope',12);$t->string('title',110);$t->string('title_bn',110);$t->string('message',250);$t->string('message_bn',250);$t->unsignedTinyInteger('priority')->default(0);$t->unsignedInteger('target_count')->default(0);$t->timestamps();});
        if(!Schema::hasTable('authority_notification_events'))Schema::create('authority_notification_events',function(Blueprint $t){$t->id();$t->unsignedBigInteger('business_id')->index();$t->string('kind',50);$t->string('event_key',64)->unique();$t->unsignedBigInteger('campaign_id')->nullable()->index();$t->string('title',110);$t->string('title_bn',110);$t->string('message',250);$t->string('message_bn',250);$t->unsignedTinyInteger('priority')->default(0);$t->unsignedBigInteger('subscription_id')->nullable();$t->timestamp('subscription_end')->nullable();$t->boolean('owner_pending')->default(false);$t->timestamp('owner_synced_at')->nullable();$t->timestamp('retry_at')->nullable();$t->string('owner_result',20)->nullable();$t->timestamp('created_at')->index();$t->index(['owner_pending','owner_synced_at','id'],'auth_notice_pending');});
        if(!Schema::hasTable('authority_notification_reads'))Schema::create('authority_notification_reads',function(Blueprint $t){$t->unsignedBigInteger('authority_user_id');$t->unsignedBigInteger('event_id');$t->timestamp('read_at');$t->primary(['authority_user_id','event_id'],'auth_notice_read_pk');});
        if(!Schema::hasTable('authority_notification_states'))Schema::create('authority_notification_states',function(Blueprint $t){$t->unsignedBigInteger('business_id')->primary();$t->string('state',30);$t->unsignedBigInteger('revision')->default(0);$t->timestamp('updated_at');});
        if(!Schema::hasTable('authority_notification_scan'))Schema::create('authority_notification_scan',function(Blueprint $t){$t->unsignedTinyInteger('id')->primary();$t->timestamp('activated_at');$t->unsignedBigInteger('cursor')->default(0);$t->timestamp('last_success_at')->nullable();});
        DB::table('authority_notification_scan')->insertOrIgnore(['id'=>1,'activated_at'=>now(),'cursor'=>0]);
        // Register only missing navigation. Do not re-enable or grant existing scopes.
        $module=DB::table('authority_modules')->where('slug','platform-settings')->first();
        if(!$module){$id=DB::table('authority_modules')->insertGetId(['slug'=>'platform-settings','name'=>'Authority Settings','name_bn'=>'অথরিটি সেটিংস','icon'=>'settings','sort_order'=>30,'code'=>'AUTH-PLAT-SET','is_active'=>true,'approval_status'=>'Approved','created_at'=>now(),'updated_at'=>now()]);}else $id=$module->id;
        $menu=DB::table('authority_menus')->where('module_id',$id)->where('slug','notifications')->first();
        if(!$menu){$mid=DB::table('authority_menus')->insertGetId(['module_id'=>$id,'slug'=>'notifications','name'=>'Notifications','name_bn'=>'নোটিফিকেশন','icon'=>'bell','sort_order'=>40,'code'=>'AUTH-NOTIFY','is_active'=>true,'approval_status'=>'Approved','created_at'=>now(),'updated_at'=>now()]);}else $mid=$menu->id;
        foreach(['dashboard'=>['Dashboard','ড্যাশবোর্ড'],'inbox'=>['Notification Center','নোটিফিকেশন সেন্টার'],'channel-access'=>['Channel Access','চ্যানেল অ্যাক্সেস'],'announcements'=>['Announcements','ঘোষণা'],'templates'=>['Global Templates','গ্লোবাল টেমপ্লেট']] as $slug=>$labels){
            DB::table('authority_child_menus')->insertOrIgnore(['menu_id'=>$mid,'slug'=>$slug,'name'=>$labels[0],'name_bn'=>$labels[1],'route_name'=>'authority.admin.notifications.'.$slug.'.index','sort_order'=>array_search($slug,['dashboard','inbox','channel-access','announcements','templates'],true)*10,'code'=>'AUTH-NOTIFY-'.strtoupper($slug),'is_active'=>true,'approval_status'=>'Approved','created_at'=>now(),'updated_at'=>now()]);
        }
    }
    public function down(): void {throw new RuntimeException('Restore verified database backup for rollback.');}
};
