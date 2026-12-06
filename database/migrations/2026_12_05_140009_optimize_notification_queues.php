<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    private const INDEXES=[
        'business_notification_deliveries'=>[
            'notice_delivery_stale_idx'=>['status','claimed_at','id'],
            'notice_delivery_age_idx'=>['status','created_at','id'],
            'notice_delivery_due_tenant_idx'=>['business_id','status','available_at'],
            'notice_delivery_tenant_date_idx'=>['business_id','created_at'],
            'notice_delivery_global_date_idx'=>['created_at','status'],
        ],
        'notifications'=>['notice_recipient_time_idx'=>['notifiable_type','notifiable_id','created_at']],
        'approval_events'=>['notice_approval_import_idx'=>['notification_synced_at','notification_retry_at','id']],
    ];
    public function up(): void
    {
        foreach(self::INDEXES as $table=>$indexes){
            if(!Schema::hasTable($table))throw new RuntimeException('Missing notification prerequisite table: '.$table);
            foreach($indexes as $name=>$columns){
                if(!Schema::hasColumns($table,$columns))throw new RuntimeException('Missing notification prerequisite columns: '.$table);
                if(!Schema::hasIndex($table,$name))Schema::table($table,fn(Blueprint $t)=>$t->index($columns,$name));
            }
        }
    }
    public function down(): void
    {
        // Index-only rollback; notification history, unique keys and business records are not changed.
        foreach(self::INDEXES as $table=>$indexes)if(Schema::hasTable($table))foreach($indexes as $name=>$columns)if(Schema::hasIndex($table,$name))Schema::table($table,fn(Blueprint $t)=>$t->dropIndex($name));
    }
};
