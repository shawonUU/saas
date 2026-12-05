<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('branches')||!Schema::hasColumn('restaurant_productions','posting_status'))throw new RuntimeException('Complete the previous branch phases first.');
        // Existing dining operations were confined to the primary workspace. Backfill
        // that logical workspace, not an inferred physical location or financial history.
        if(DB::table('master_data_requests')->whereIn('master_slug',['dining-areas','tables'])->where('approval_status','Pending')->exists()||DB::table('approval_deferred_actions')->where('approval_status','Pending')->where(function($q){$q->where('route_name','like','business.admin.restaurant.dining.reservations.%')->orWhere('route_name','like','business.admin.configurations.dining-areas.%')->orWhere('route_name','like','business.admin.configurations.tables.%');})->exists())throw new RuntimeException('Resolve pending dining/reservation approval requests with the previous code first.');
        foreach(['config_dining_areas','config_dining_tables','restaurant_reservations'] as $table){
            $missing=DB::table($table.' as d')->leftJoin('branches as b',function($j){$j->on('b.business_id','=','d.business_id')->where('b.default_key',1)->whereNull('b.deleted_at')->where('b.is_active',true)->where('b.approval_status','Approved');})->whereNull('b.id')->exists();
            if($missing)throw new RuntimeException('A primary branch is missing for '.$table.'.');
        }
        foreach([['config_dining_tables','config_dining_areas','dining_area_id'],['restaurant_reservations','config_dining_tables','dining_table_id']] as [$table,$parent,$key]){
            if(DB::table($table.' as d')->leftJoin($parent.' as p',fn($j)=>$j->on('p.id','=','d.'.$key)->on('p.business_id','=','d.business_id'))->whereNull('p.id')->exists())throw new RuntimeException('Reconcile orphaned/foreign dining references in '.$table.' before migrating.');
        }
        if(DB::table('restaurant_reservations as r')->leftJoin('orders as o',function($j){$j->on('o.id','=','r.order_id')->on('o.business_id','=','r.business_id')->on('o.dining_table_id','=','r.dining_table_id')->where('o.channel','restaurant');})->whereNotNull('r.order_id')->whereNull('o.id')->exists())throw new RuntimeException('Reconcile historical reservation/order links before migrating.');
        foreach(['config_dining_areas','config_dining_tables','restaurant_reservations'] as $table){
            if(!Schema::hasColumn($table,'branch_id'))Schema::table($table,function(Blueprint $t){$t->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();$t->index(['business_id','branch_id']);});
        }
        DB::transaction(function(){
            DB::table('branches')->where('default_key',1)->whereNull('deleted_at')->orderBy('id')->chunkById(100,function($rows){
                foreach($rows as $row)DB::table('config_dining_areas')->where('business_id',$row->business_id)->whereNull('branch_id')->update(['branch_id'=>$row->id]);
            });
            foreach([['config_dining_tables','config_dining_areas','dining_area_id'],['restaurant_reservations','config_dining_tables','dining_table_id']] as [$table,$parent,$key]){
                DB::table($table)->whereNull('branch_id')->orderBy('id')->chunkById(200,function($rows)use($table,$parent,$key){
                    foreach($rows as $row){$branch=DB::table($parent)->where('business_id',$row->business_id)->where('id',$row->{$key})->value('branch_id');if(!$branch)throw new RuntimeException('Missing parent branch: '.$table.' #'.$row->id);DB::table($table)->where('id',$row->id)->update(['branch_id'=>$branch]);}
                });
                if(DB::table($table.' as d')->join($parent.' as p',fn($j)=>$j->on('p.id','=','d.'.$key)->on('p.business_id','=','d.business_id'))->whereColumn('d.branch_id','!=','p.branch_id')->exists())throw new RuntimeException('Conflicting historical branch in '.$table.'.');
            }
            foreach(['config_dining_areas','config_dining_tables','restaurant_reservations'] as $table)if(DB::table($table)->whereNull('branch_id')->exists())throw new RuntimeException('Incomplete dining location backfill: '.$table);
        });
    }
    public function down(): void {throw new RuntimeException('Restore coordinated source and database backups; dining branch history is forward-only.');}
};
