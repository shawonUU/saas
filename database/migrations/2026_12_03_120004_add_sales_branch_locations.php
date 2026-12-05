<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        // Keep reviewed historical snapshots immutable. Old pending documents must be resolved on old code.
        if(DB::table('approval_requests')->where('approval_status','Pending')->whereIn('subject_table',['orders','returns','sales_action_requests','finance_payment_requests'])->exists())throw new RuntimeException('Resolve pending sales/payment approvals before adding locations.');
        if(DB::table('approval_deferred_actions')->where('approval_status','Pending')->where(function($q){$q->where('route_name','like','business.admin.sales.%')->orWhere('route_name','like','business.admin.finance.receivables.%')->orWhere('route_name','like','business.admin.finance.payables.%');})->exists())throw new RuntimeException('Resolve legacy sales/payment approvals first.');
        foreach(['orders','returns','sales_action_requests','finance_payment_requests'] as $table){
            if(!Schema::hasColumn($table,'branch_id'))Schema::table($table,function(Blueprint $t){$t->foreignId('branch_id')->nullable()->constrained('branches');$t->index(['business_id','branch_id']);});
            if(!Schema::hasColumn($table,'warehouse_id'))Schema::table($table,fn(Blueprint $t)=>$t->foreignId('warehouse_id')->nullable()->constrained('warehouses'));
        }
        // Historical source rows remain NULL (unallocated). Do not invent locations or rewrite journals.
    }
    public function down(): void {throw new RuntimeException('Forward-only location migration. Restore coordinated source/database backup.');}
};
