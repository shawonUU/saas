<?php
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('approval_requests','action_key')||!Schema::hasTable('finance_payment_requests'))throw new RuntimeException('Install and migrate document approval Phases 1–3 first.');
        if(DB::table('approval_deferred_actions')->whereIn('route_name',ApprovalActionRegistry::SALES_ROUTES)->where('approval_status','Pending')->exists())throw new RuntimeException('Resolve the legacy deferred sales actions before migration.');
        // No assumptions about historical approval status: NULL posting_status means legacy/unmigrated lifecycle.
        foreach(['orders','returns'] as $table){
            if(!Schema::hasColumn($table,'posting_status'))Schema::table($table,function(Blueprint $t)use($table){
                $t->string('posting_status',24)->nullable()->index();$t->date('posting_business_date')->nullable();$t->string('request_hash',64)->nullable();$t->longText('approval_input')->nullable();
                if($table==='returns'){$t->timestamp('posted_at')->nullable();$t->uuid('request_key')->nullable();$t->unique(['business_id','request_key'],'sale_return_request_unique');}
            });
        }
        if(!Schema::hasTable('sales_action_requests'))Schema::create('sales_action_requests',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();$t->string('kind',12);$t->unsignedBigInteger('document_id');$t->string('document_no');$t->decimal('amount',16,2);
            $t->string('reason')->nullable();$t->string('method',20)->nullable();$t->string('reference_no')->nullable();$t->uuid('request_key');$t->string('request_hash',64);
            $t->string('posting_status',24)->default('not_posted');$t->timestamp('posted_at')->nullable();$t->date('posting_business_date')->nullable();$t->unique(['business_id','request_key'],'sales_action_request_unique');$t->erpCommonColumns();$t->index(['business_id','kind','document_id','approval_status'],'sales_action_document_status');
        });
    }
    public function down(): void {throw new RuntimeException('Restore a reviewed backup; do not erase sales approval history.');}
};
