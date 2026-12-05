<?php
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('approval_requests','action_key')) throw new RuntimeException('Install and migrate Phase 1 first.');
        if (DB::table('approval_deferred_actions')->whereIn('route_name',ApprovalActionRegistry::INVENTORY_ROUTES)->where('approval_status','Pending')->exists()) throw new RuntimeException('Resolve or cancel old pending inventory approvals before migrating.');
        // Verify historical transfers/wastage against actual stock and journal evidence, not the old default Pending flag.
        // The historical adjustment rows remain in stock_movements/journals with their original IDs.
        $transfers=DB::table('stock_transfers');
        if (Schema::hasColumn('stock_transfers','posting_status')) $transfers->whereNull('posting_status');
        foreach ($transfers->orderBy('id')->cursor() as $row) {
            $items=DB::table('stock_transfer_items')->where('business_id',$row->business_id)->where('stock_transfer_id',$row->id)->whereNull('deleted_at')->get();
            $moves=DB::table('stock_movements')->where('business_id',$row->business_id)->where('source_type','transfer')->where('source_id',$row->id)->whereNull('deleted_at')->get();
            if (in_array($row->approval_status,['Rejected','Cancelled'],true) || $row->deleted_at || $items->count()!==1 || $moves->count()!==2) throw new RuntimeException('Reconcile legacy stock transfer #'.$row->id.' before migration.');
            $item=$items->first();$qty=(float)$item->quantity;
            $out=$moves->first(fn($m)=>$m->kind==='transfer_out' && (int)$m->warehouse_id===(int)$row->from_warehouse_id && (int)$m->variant_id===(int)$item->variant_id && round((float)$m->quantity+$qty,3)===0.0);
            $in=$moves->first(fn($m)=>$m->kind==='transfer_in' && (int)$m->warehouse_id===(int)$row->to_warehouse_id && (int)$m->variant_id===(int)$item->variant_id && round((float)$m->quantity-$qty,3)===0.0);
            if (!$out || !$in || $qty<=0) throw new RuntimeException('Stock movements do not match legacy transfer #'.$row->id.'. Reconcile before migration.');
        }
        $wastages=DB::table('restaurant_wastages');
        if (Schema::hasColumn('restaurant_wastages','posting_status')) $wastages->whereNull('posting_status');
        foreach ($wastages->orderBy('id')->cursor() as $row) {
            $moves=DB::table('stock_movements')->where('business_id',$row->business_id)->where('source_type','restaurant_wastage')->where('source_id',$row->id)->whereNull('deleted_at')->get();
            $m=$moves->first();
            $journal=DB::table('journals')->where('business_id',$row->business_id)->where('source_type','restaurant_wastage')->where('source_id',$row->id)->whereNull('deleted_at')->exists();
            if (in_array($row->approval_status,['Rejected','Cancelled'],true) || $row->deleted_at || !$row->posted_at || $moves->count()!==1 || $m->kind!=='wastage' || (int)$m->variant_id!==(int)$row->variant_id || (int)$m->warehouse_id!==(int)$row->warehouse_id || round((float)$m->quantity+(float)$row->quantity,3)!==0.0 || (round((float)$row->quantity*(float)$row->unit_cost,2)>0 && !$journal)) throw new RuntimeException('Reconcile legacy wastage #'.$row->id.' before migration.');
        }
        if (!Schema::hasColumn('stock_transfers','posting_status')) Schema::table('stock_transfers',function(Blueprint $t){
            $t->string('posting_status',24)->nullable()->index();$t->timestamp('posted_at')->nullable();$t->uuid('request_key')->nullable();$t->string('request_hash',64)->nullable();$t->unique(['business_id','request_key'],'transfer_document_request_unique');
        });
        if (!Schema::hasColumn('stock_transfer_items','unit_cost')) Schema::table('stock_transfer_items',fn(Blueprint $t)=>$t->decimal('unit_cost',16,2)->nullable());
        if (!Schema::hasColumn('restaurant_wastages','posting_status')) Schema::table('restaurant_wastages',function(Blueprint $t){$t->string('posting_status',24)->nullable()->index();$t->string('request_hash',64)->nullable();});
        Schema::table('restaurant_wastages',fn(Blueprint $t)=>$t->timestamp('posted_at')->nullable()->change());
        if (!Schema::hasTable('stock_adjustments')) Schema::create('stock_adjustments',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->index();$t->foreignId('warehouse_id')->constrained('warehouses');$t->foreignId('variant_id')->constrained('variants');
            $t->decimal('quantity',16,3);$t->decimal('unit_cost',16,2);$t->string('note',255);$t->uuid('request_key');$t->string('request_hash',64);
            $t->string('posting_status',24)->default('not_posted')->index();$t->timestamp('posted_at')->nullable();$t->unique(['business_id','request_key'],'adjustment_document_request_unique');$t->erpCommonColumns();
        });
        DB::transaction(function(){
            DB::table('stock_transfer_items')->whereIn('stock_transfer_id',DB::table('stock_transfers')->whereNull('posting_status')->select('id'))->update(['approval_status'=>'Approved']);
            DB::table('stock_transfers')->whereNull('posting_status')->update(['posting_status'=>'posted','approval_status'=>'Approved']);
            DB::table('restaurant_wastages')->whereNull('posting_status')->update(['posting_status'=>'posted','approval_status'=>'Approved']);
        });
    }
    public function down(): void { throw new RuntimeException('Restore the reviewed database backup instead of dropping inventory approval history.'); }
};
