<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('warehouses','branch_id')||!Schema::hasColumn('orders','warehouse_id')||!Schema::hasColumn('approval_requests','action_key'))throw new RuntimeException('Migrate the previous branch and approval phases first.');
        if(DB::table('approval_deferred_actions')->where('route_name','business.admin.restaurant.production.store')->where('approval_status','Pending')->exists())throw new RuntimeException('Resolve or cancel legacy pending production requests using the previous source before migration.');
        // Reconcile historical batches with immutable stock movements before changing status.
        $legacy=DB::table('restaurant_productions');
        if(Schema::hasColumn('restaurant_productions','posting_status'))$legacy->whereNull('posting_status');
        foreach($legacy->orderBy('id')->cursor() as $row){
            $bad=fn()=>throw new RuntimeException('Reconcile historical production #'.$row->id.' before migrating.');
            if(!$row->posted_at||$row->approval_status!=='Approved'||(float)$row->quantity<=0||!DB::table('warehouses')->where('business_id',$row->business_id)->where('id',$row->warehouse_id)->whereNotNull('branch_id')->exists())$bad();
            $ingredients=json_decode((string)$row->ingredients,true,512,JSON_THROW_ON_ERROR);
            if(!is_array($ingredients)||!$ingredients)$bad();
            $expected=[];
            foreach($ingredients as $i){
                if(!isset($i['ingredient_variant_id'],$i['quantity'],$i['unit_cost'])||(float)$i['quantity']<=0)$bad();
                $expected[]=['ingredient-consumption',(int)$i['ingredient_variant_id'],number_format(-(float)$i['quantity'],3,'.',''),number_format((float)$i['unit_cost'],2,'.','')];
            }
            $expected[]=['production',(int)$row->food_variant_id,number_format((float)$row->quantity,3,'.',''),number_format(round((float)$row->total_cost/(float)$row->quantity,2),2,'.','')];
            $actual=[];
            foreach(DB::table('stock_movements')->where('business_id',$row->business_id)->where('source_type','restaurant_production')->where('source_id',$row->id)->whereNull('deleted_at')->get() as $m){
                if((int)$m->warehouse_id!==(int)$row->warehouse_id)$bad();
                $actual[]=[$m->kind,(int)$m->variant_id,number_format((float)$m->quantity,3,'.',''),number_format((float)$m->unit_cost,2,'.','')];
            }
            sort($actual);sort($expected);if($actual!==$expected)$bad();
        }
        if(!Schema::hasColumn('restaurant_productions','posting_status'))Schema::table('restaurant_productions',fn(Blueprint $t)=>$t->string('posting_status',24)->nullable()->index());
        if(!Schema::hasColumn('restaurant_productions','request_hash'))Schema::table('restaurant_productions',fn(Blueprint $t)=>$t->string('request_hash',64)->nullable());
        Schema::table('restaurant_productions',fn(Blueprint $t)=>$t->timestamp('posted_at')->nullable()->change());
        DB::transaction(fn()=>DB::table('restaurant_productions')->whereNull('posting_status')->update(['posting_status'=>'posted']));
    }
    public function down(): void
    {
        throw new RuntimeException('Restore the pre-upgrade source and database backup together; pending batches cannot be downgraded safely.');
    }
};
