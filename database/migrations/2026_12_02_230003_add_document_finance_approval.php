<?php
use App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('approval_requests','action_key')||!Schema::hasColumn('stock_transfers','posting_status')) throw new RuntimeException('Install and migrate document approval Phases 1 and 2 first.');
        if (DB::table('approval_deferred_actions')->whereIn('route_name',ApprovalActionRegistry::FINANCE_ROUTES)->where('approval_status','Pending')->exists()) throw new RuntimeException('Resolve or cancel pending legacy finance requests under the old source first.');
        // All old documents must have an actual, balanced source journal before backfilling posting state.
        foreach (['expenses'=>'expense','manual_journals'=>'manual','cash_transfers'=>'cash_transfer'] as $table=>$source) {
            $query=DB::table($table);
            if (Schema::hasColumn($table,'posting_status')) $query->whereNull('posting_status');
            foreach($query->orderBy('id')->cursor() as $row){
                $journal=DB::table('journals')->where('business_id',$row->business_id)->where('source_type',$source)->where('source_id',$row->id)->whereNull('deleted_at')->first();
                if (!$journal||$row->deleted_at||in_array($row->approval_status,['Rejected','Cancelled'],true)||($source==='manual'&&(int)$row->journal_id!==(int)$journal->id)) throw new RuntimeException('Reconcile legacy '.$table.' #'.$row->id.' before migration.');
                $lines=DB::table('journal_lines')->where('business_id',$row->business_id)->where('journal_id',$journal->id)->whereNull('deleted_at')->selectRaw('SUM(debit) AS debit, SUM(credit) AS credit')->first();
                $debit=round((float)$lines->debit,2);$credit=round((float)$lines->credit,2);
                if ($debit<=0||$debit!==$credit||($source!=='manual'&&$debit!==round((float)$row->amount,2))) throw new RuntimeException('Unbalanced or mismatched legacy '.$table.' #'.$row->id.'. Reconcile before migration.');
            }
        }
        foreach (['expenses','manual_journals','cash_transfers'] as $table) {
            if (!Schema::hasColumn($table,'posting_status')) Schema::table($table,function(Blueprint $t)use($table){
                $t->string('posting_status',24)->nullable()->index();$t->timestamp('posted_at')->nullable();$t->date('posting_business_date')->nullable();
                $t->uuid('request_key')->nullable();$t->string('request_hash',64)->nullable();
                $t->unique(['business_id','request_key'],'finance_'.$table.'_req_unique');
                if ($table==='manual_journals') $t->longText('draft_lines')->nullable();
            });
        }
        if (!Schema::hasTable('finance_payment_requests')) Schema::create('finance_payment_requests',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();$t->string('kind',12);$t->unsignedBigInteger('document_id');$t->string('document_no');$t->unsignedBigInteger('party_id')->default(0);
            $t->decimal('amount',16,2);$t->string('method',20);$t->string('reference_no')->nullable();$t->uuid('request_key');$t->string('request_hash',64);$t->uuid('payment_key');$t->unsignedBigInteger('posted_payment_id')->nullable();
            $t->string('posting_status',24)->default('not_posted');$t->timestamp('posted_at')->nullable();$t->date('posting_business_date')->nullable();
            $t->unique(['business_id','request_key'],'finance_payment_request_unique');$t->unique(['business_id','payment_key'],'finance_payment_post_key_unique');$t->unique(['business_id','posted_payment_id'],'finance_payment_posted_id_unique');$t->index(['business_id','kind','posting_status'],'finance_payment_kind_status_idx');$t->erpCommonColumns();
        });
        DB::transaction(function(){
            foreach (['expenses'=>'expense','manual_journals'=>'manual','cash_transfers'=>'cash_transfer'] as $table=>$source) {
                DB::table($table)->whereNull('posting_status')->orderBy('id')->chunkById(200,function($rows)use($table,$source){
                    foreach($rows as $row){
                        $journal=DB::table('journals')->where('business_id',$row->business_id)->where('source_type',$source)->where('source_id',$row->id)->whereNull('deleted_at')->first();
                        if (!$journal) throw new RuntimeException('Legacy source journal missing.');
                        DB::table($table)->where('business_id',$row->business_id)->where('id',$row->id)->whereNull('posting_status')->update(['approval_status'=>'Approved','posting_status'=>'posted','posted_at'=>$journal->posted_at,'posting_business_date'=>$journal->business_date]);
                    }
                });
            }
        });
    }
    public function down(): void { throw new RuntimeException('Restore a reviewed backup; do not erase finance approval history.'); }
};
