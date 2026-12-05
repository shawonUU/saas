<?php
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Resolve old encrypted purchase requests under the old code before migration.
        if (DB::table('approval_deferred_actions')->whereIn('route_name',ApprovalActionRegistry::ROUTES)->where('approval_status','Pending')->exists()) {
            throw new RuntimeException('Resolve or cancel pending legacy PO/GRN approvals before installing document approval.');
        }
        // The old create() posted the journal in the same transaction. Never assume an orphan receipt was posted.
        $legacy=DB::table('purchases')->whereNotExists(function($q){$q->selectRaw('1')->from('journals')->whereColumn('journals.business_id','purchases.business_id')->whereColumn('journals.source_id','purchases.id')->where('journals.source_type','purchase');});
        if (Schema::hasColumn('purchases','posting_status')) $legacy->whereNull('posting_status');
        $conflict=DB::table('purchases')->whereIn('approval_status',['Rejected','Cancelled']);
        if (Schema::hasColumn('purchases','posting_status')) $conflict->whereNull('posting_status');
        if ($conflict->exists()) throw new RuntimeException('Legacy GRN has conflicting approval status. Reconcile before migrating.');
        if ($legacy->exists()) throw new RuntimeException('Legacy GRN without purchase journal found. Reconcile stock/accounts before migrating.');
        if (DB::table('purchase_orders')->whereIn('status',['approved','partial','received'])->whereIn('approval_status',['Rejected','Cancelled'])->exists()) throw new RuntimeException('Conflicting legacy PO approval status. Reconcile before migrating.');
        if (!Schema::hasColumn('approval_requests','action_key')) Schema::table('approval_requests',function(Blueprint $t){
            $t->string('action_key',100)->nullable()->index();
            $t->longText('document_snapshot')->nullable();
            $t->longText('step_snapshot')->nullable();
            $t->string('execution_status',24)->nullable();
            $t->timestamp('executed_at')->nullable();
        });
        if (!Schema::hasColumn('purchase_orders','request_key')) Schema::table('purchase_orders',function(Blueprint $t){
            $t->uuid('request_key')->nullable();$t->string('request_hash',64)->nullable();
            $t->unique(['business_id','request_key'],'po_document_request_unique');
        });
        if (!Schema::hasColumn('purchases','posting_status')) Schema::table('purchases',function(Blueprint $t){
            $t->string('posting_status',24)->nullable()->index();$t->timestamp('posted_at')->nullable();
            $t->uuid('request_key')->nullable();$t->string('request_hash',64)->nullable();
            $t->unsignedBigInteger('purchase_order_id')->nullable()->index();
            $t->decimal('requested_payment',16,2)->default(0);$t->string('requested_payment_method',20)->default('cash');
            $t->unique(['business_id','request_key'],'grn_document_request_unique');
        });
        if (!Schema::hasColumn('purchase_items','purchase_order_item_id')) Schema::table('purchase_items',fn(Blueprint $t)=>$t->unsignedBigInteger('purchase_order_item_id')->nullable()->index());
        // Leave draft PO approval_status as Pending in the existing enum; business status distinguishes Draft from Submitted.
        DB::transaction(function(){
            DB::table('purchase_orders')->whereIn('status',['approved','partial','received'])->where('approval_status','Pending')->update(['approval_status'=>'Approved']);
            DB::table('purchases')->whereNull('posting_status')->update(['posting_status'=>'posted','approval_status'=>'Approved']);
            // Historical posted_at is intentionally not invented; historical journal retains the real timestamp.
        });
    }
    public function down(): void { throw new RuntimeException('Document approval migration requires a reviewed database restore; do not drop approval history.'); }
};
