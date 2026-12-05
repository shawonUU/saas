<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('approval_requests','action_key')||!Schema::hasTable('gateway_settlement_requests'))throw new RuntimeException('Install and migrate earlier approval phases.');
        $tables=['business_customers','config_suppliers','config_units','config_sizes','config_colors','config_brands','config_categories','config_sub_categories','config_taxes','config_currencies','config_payment_methods','config_shipping_methods'];
        $routes=[];foreach(['customers','suppliers','units','sizes','colors','brands','categories','sub-categories','taxes','currencies','payment-methods','shipping-methods'] as $slug)foreach(['store','update','destroy'] as $operation)$routes[]='business.admin.configurations.'.$slug.'.'.$operation;
        if(DB::table('approval_requests')->whereIn('subject_table',$tables)->where('approval_status','Pending')->exists()||DB::table('approval_deferred_actions')->whereIn('route_name',$routes)->where('approval_status','Pending')->exists())throw new RuntimeException('Resolve legacy master-data approvals under the old source before migration.');
        if(!Schema::hasTable('master_data_requests'))Schema::create('master_data_requests',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $t->string('master_slug',40);$t->unsignedBigInteger('record_id');$t->string('operation',12);$t->unsignedBigInteger('requested_by');
            $t->longText('before_data');$t->longText('after_data');$t->string('target_hash',64);$t->string('pending_key',100)->nullable();
            $t->string('approval_status',20)->default('Pending');$t->unsignedBigInteger('decided_by')->nullable();$t->timestamp('decided_at')->nullable();$t->timestamps();
            $t->unique(['business_id','pending_key'],'master_data_pending_unique');$t->index(['business_id','master_slug','record_id','approval_status'],'master_data_record_status');
        });
    }
    public function down(): void {throw new RuntimeException('Restore a reviewed backup; do not erase master data approval history.');}
};
