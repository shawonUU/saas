<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if(DB::table('approval_requests')->where('approval_status','Pending')->whereIn('action_key',['ecommerce.online-order.confirm','ecommerce.return.post','ecommerce.order.cancel','ecommerce.fulfillment.update','logistics.delivery.update','finance.gateway-settlement.post'])->exists())throw new RuntimeException('Resolve pending online approvals on the previous source first.');
        if(DB::table('orders')->where('channel','online')->where('approval_status','Pending')->where('posting_status','not_posted')->whereNull('deleted_at')->whereNull('branch_id')->exists())throw new RuntimeException('Resolve unallocated pending online orders first.');
        if(DB::table('approval_deferred_actions')->where('approval_status','Pending')->where(function($q){$q->where('route_name','like','business.admin.ecommerce.online-orders.%')->orWhere('route_name','like','business.admin.logistics.delivery.%')->orWhere('route_name','like','business.admin.logistics.courier.%')->orWhere('route_name','like','business.admin.finance.banking.bank-reconciliation.%');})->exists())throw new RuntimeException('Resolve legacy online and courier approvals first.');
        foreach(['delivery_change_requests','gateway_settlement_requests'] as $table)if(DB::table($table)->whereNull('deleted_at')->where('approval_status','Pending')->exists())throw new RuntimeException('Resolve pending '.$table.' before migration.');
        foreach(['delivery_change_requests','gateway_settlement_requests'] as $table){
            if(!Schema::hasColumn($table,'branch_id'))Schema::table($table,function(Blueprint $t){$t->foreignId('branch_id')->nullable()->constrained('branches');$t->index(['business_id','branch_id']);});
            if(!Schema::hasColumn($table,'warehouse_id'))Schema::table($table,fn(Blueprint $t)=>$t->foreignId('warehouse_id')->nullable()->constrained('warehouses'));
        }
        // Posted historical orders and journals retain their original records, including NULL locations.
    }
    public function down(): void {throw new RuntimeException('Forward-only location migration. Restore a coordinated source/database backup.');}
};
