<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        // Restart-safe DDL. No stock, journal, order or historical date is rewritten.
        if (!Schema::hasTable('branches')) Schema::create('branches', function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->index();$t->string('code',30);$t->string('name');$t->string('name_bn')->nullable();$t->string('address',1000)->nullable();$t->string('phone',40)->nullable();
            $t->boolean('is_default')->default(false);$t->unsignedTinyInteger('default_key')->nullable();
            $t->unique(['business_id','code']);$t->unique(['business_id','default_key']);$t->erpCommonColumns();
        });
        if (!Schema::hasColumn('business_users','all_branches')) Schema::table('business_users',fn(Blueprint $t)=>$t->boolean('all_branches')->default(false));
        if (!Schema::hasTable('business_user_branches')) Schema::create('business_user_branches',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->index();$t->foreignId('business_user_id')->constrained('business_users');$t->foreignId('branch_id')->constrained('branches');$t->date('business_date')->nullable();$t->timestamps();
            $t->unique(['business_user_id','branch_id']);$t->index(['business_id','branch_id']);
        });
        if (!Schema::hasTable('branch_access_requests')) Schema::create('branch_access_requests',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->index();$t->foreignId('target_user_id')->constrained('business_users');$t->foreignId('requested_by');$t->text('before_data');$t->text('after_data');$t->unsignedBigInteger('pending_key')->nullable();$t->unique(['business_id','pending_key']);$t->string('approval_status',20)->default('Pending');$t->foreignId('decided_by')->nullable();$t->timestamp('decided_at')->nullable();$t->date('business_date')->nullable();$t->timestamps();
        });
        if (!Schema::hasColumn('warehouses','branch_id')) Schema::table('warehouses',function(Blueprint $t){$t->foreignId('branch_id')->nullable()->constrained('branches');$t->index(['business_id','branch_id']);});
        DB::table('businesses')->select('id')->orderBy('id')->chunkById(100,function($rows){
            foreach($rows as $row) DB::transaction(function()use($row){
                DB::table('businesses')->where('id',$row->id)->lockForUpdate()->first();
                DB::table('branches')->insertOrIgnore(['business_id'=>$row->id,'code'=>'MAIN','name'=>'Main Branch','name_bn'=>'প্রধান শাখা','is_default'=>true,'default_key'=>1,'approval_status'=>'Approved','is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
                $id=DB::table('branches')->where('business_id',$row->id)->where('default_key',1)->value('id');
                if(!$id)throw new RuntimeException('Missing default branch for business '.$row->id);
                // The default branch is the existing legacy workspace, NOT an inferred historic physical location.
                DB::table('warehouses')->where('business_id',$row->id)->whereNull('branch_id')->update(['branch_id'=>$id]);
                if(!DB::table('warehouses')->where('business_id',$row->id)->exists()) DB::table('warehouses')->insert(['business_id'=>$row->id,'branch_id'=>$id,'code'=>'MAIN','name'=>'Main Warehouse','is_default'=>true,'is_active'=>true,'approval_status'=>'Approved','created_at'=>now(),'updated_at'=>now()]);
                DB::table('business_users')->where('business_id',$row->id)->select('id')->orderBy('id')->chunkById(200,function($users)use($row,$id){
                    foreach($users as $user) {
                        if(!DB::table('business_user_branches')->where('business_id',$row->id)->where('business_user_id',$user->id)->exists()) DB::table('business_user_branches')->insertOrIgnore(['business_id'=>$row->id,'business_user_id'=>$user->id,'branch_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
                    }
                });
            });
        });
    }
    public function down(): void
    {
        // Dropping location links after operational use would lose access/history. Restore a verified backup instead.
        throw new RuntimeException('Branch foundation is forward-only. Restore a coordinated database and source backup to roll back.');
    }
};
