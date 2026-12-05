<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        // Existing pending approval snapshots cannot be rewritten after a user reviewed them.
        if(DB::table('approval_requests')->where('approval_status','Pending')->whereIn('subject_table',['purchase_orders','purchases'])->exists())throw new RuntimeException('Resolve or cancel pending PO/GRN approvals before migrating locations.');
        if(DB::table('approval_deferred_actions')->where('approval_status','Pending')->where('route_name','like','business.admin.purchase.%')->exists())throw new RuntimeException('Resolve legacy purchase requests first.');
        foreach(['purchase_orders','purchases'] as $table){
            if(!Schema::hasColumn($table,'branch_id'))Schema::table($table,function(Blueprint $t){$t->foreignId('branch_id')->nullable()->constrained('branches');$t->index(['business_id','branch_id']);});
            if(!Schema::hasColumn($table,'warehouse_id'))Schema::table($table,fn(Blueprint $t)=>$t->foreignId('warehouse_id')->nullable()->constrained('warehouses'));
        }
        // Existing purchasing always used MAIN; preserve actual receipt warehouse where ledger proves it.
        // Default branch is a legacy logical workspace, not an inferred historical physical address.
        DB::table('businesses')->select('id')->orderBy('id')->chunkById(100,function($businesses){foreach($businesses as $b)DB::transaction(function()use($b){
            $branch=DB::table('branches')->where('business_id',$b->id)->where('default_key',1)->first();
            $main=DB::table('warehouses')->where('business_id',$b->id)->where('code','MAIN')->whereNull('deleted_at')->first();
            $hasDocuments=DB::table('purchase_orders')->where('business_id',$b->id)->exists()||DB::table('purchases')->where('business_id',$b->id)->exists();
            if(!$hasDocuments)return;
            if(!$branch||!$main||(int)$main->branch_id!==(int)$branch->id)throw new RuntimeException('Missing legacy MAIN location for business '.$b->id);
            DB::table('purchase_orders')->where('business_id',$b->id)->whereNull('branch_id')->update(['branch_id'=>$branch->id,'warehouse_id'=>$main->id]);
            DB::table('purchases')->where('business_id',$b->id)->whereNull('branch_id')->select('id','purchase_order_id')->orderBy('id')->chunkById(200,function($receipts)use($b,$branch,$main){foreach($receipts as $p){
                $ids=DB::table('stock_movements')->where('business_id',$b->id)->where('source_type','purchase')->where('source_id',$p->id)->whereNotNull('warehouse_id')->distinct()->pluck('warehouse_id');
                if($ids->count()>1||($ids->count()===1&&(int)$ids[0]!== (int)$main->id))throw new RuntimeException('Historical receipt warehouse differs from legacy MAIN: '.$p->id.'. Reconcile explicitly.');
                DB::table('purchases')->where('business_id',$b->id)->where('id',$p->id)->whereNull('branch_id')->update(['branch_id'=>$branch->id,'warehouse_id'=>$main->id]);
            }});
        });});
    }
    public function down(): void {throw new RuntimeException('Forward-only location migration. Restore coordinated source/database backup.');}
};
