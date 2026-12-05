<?php
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('approval_requests','action_key')||!Schema::hasTable('sales_action_requests'))throw new RuntimeException('Install and migrate earlier approval phases.');
        if(DB::table('approval_deferred_actions')->whereIn('route_name',ApprovalActionRegistry::ONLINE_REVIEW_ROUTES)->where('approval_status','Pending')->exists())throw new RuntimeException('Resolve legacy online review requests before migration.');
        if(!Schema::hasColumn('ecommerce_cancellation_requests','sale_action_request_id'))Schema::table('ecommerce_cancellation_requests',fn(Blueprint $t)=>$t->unsignedBigInteger('sale_action_request_id')->nullable()->unique('ecom_cancel_action_unique'));
        if(!Schema::hasTable('delivery_change_requests'))Schema::create('delivery_change_requests',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();$t->unsignedBigInteger('order_id');$t->string('previous_status',20);$t->string('previous_tracking',120)->nullable();$t->string('delivery_status',20);$t->string('tracking_number',120)->nullable();
            $t->uuid('request_key');$t->string('request_hash',64);$t->string('posting_status',24)->default('not_posted');$t->timestamp('posted_at')->nullable();$t->date('posting_business_date')->nullable();$t->unique(['business_id','request_key'],'delivery_change_key_unique');$t->index(['business_id','order_id','approval_status'],'delivery_change_order_status');$t->erpCommonColumns();
        });
        if(!Schema::hasTable('gateway_settlement_requests'))Schema::create('gateway_settlement_requests',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();$t->unsignedBigInteger('gateway_payment_id');$t->decimal('gross',16,2);$t->decimal('fee',16,2);$t->string('reference',100);
            $t->uuid('request_key');$t->string('request_hash',64);$t->string('posting_status',24)->default('not_posted');$t->timestamp('posted_at')->nullable();$t->date('posting_business_date')->nullable();$t->unique(['business_id','request_key'],'gateway_settlement_key_unique');$t->index(['business_id','gateway_payment_id','approval_status'],'gateway_settlement_status');$t->erpCommonColumns();
        });
    }
    public function down(): void {throw new RuntimeException('Restore a reviewed backup; do not erase online approval history.');}
};
