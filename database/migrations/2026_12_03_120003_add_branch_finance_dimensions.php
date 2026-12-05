<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if(DB::table('approval_requests')->where('approval_status','Pending')->where('subject_table','expenses')->exists()||DB::table('approval_deferred_actions')->where('approval_status','Pending')->where('route_name','like','business.admin.finance.expenses.%')->exists())throw new RuntimeException('Resolve pending expense approvals before migrating.');
        foreach(['expenses','journals','payments'] as $table){
            if(!Schema::hasColumn($table,'branch_id'))Schema::table($table,function(Blueprint $t){$t->foreignId('branch_id')->nullable()->constrained('branches');$t->index(['business_id','branch_id']);});
        }
        // All previous expenses belonged to the single legacy business workspace.
        DB::table('branches')->where('default_key',1)->orderBy('id')->chunkById(200,function($rows){foreach($rows as $branch)DB::table('expenses')->where('business_id',$branch->business_id)->whereNull('branch_id')->update(['branch_id'=>$branch->id]);});
        // Historical journal/payment dimensions remain NULL. Historical balances are not reclassified.
    }
    public function down(): void {throw new RuntimeException('Forward-only branch dimension migration. Restore coordinated source/database backup.');}
};
