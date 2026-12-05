<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if(DB::table('approval_requests')->where('approval_status','Pending')->whereIn('action_key',['finance.manual-journal.post','finance.bank-transfer.post'])->exists()||DB::table('approval_deferred_actions')->where('approval_status','Pending')->where(function($q){$q->where('route_name','like','business.admin.finance.ledger.journal-entries.manual.%')->orWhere('route_name','like','business.admin.finance.banking.bank-transfers.%');})->exists())throw new RuntimeException('Resolve pending manual voucher or cash/bank transfer approval before migration.');
        foreach(['manual_journals','cash_transfers'] as $table){
            if(DB::table($table)->whereNull('deleted_at')->where('approval_status','Pending')->where('posting_status','not_posted')->exists())throw new RuntimeException('Resolve pending '.$table.' before migration.');
            if(!Schema::hasColumn($table,'branch_id'))Schema::table($table,function(Blueprint $t){$t->foreignId('branch_id')->nullable()->constrained('branches');$t->index(['business_id','branch_id']);});
        }
        // No backfill. Existing vouchers and cash/bank transfers retain their original allocation and balances.
    }
    public function down(): void {throw new RuntimeException('Forward-only finance location migration. Restore a coordinated source/database backup.');}
};
