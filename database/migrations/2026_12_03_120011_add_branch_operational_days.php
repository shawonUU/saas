<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('branch_day_settings',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('branch_id');
            $t->boolean('manual_mode')->default(false);$t->date('open_date');$t->string('timezone',64);
            $t->time('alert_start_time');$t->time('closing_deadline');$t->unsignedBigInteger('revision')->default(1);
            $t->unsignedBigInteger('updated_by')->nullable();$t->date('business_date')->nullable();$t->timestamps();
            $t->unique(['business_id','branch_id'],'branch_day_setting_unique');
        });
        Schema::create('branch_day_closures',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('business_id');$t->unsignedBigInteger('branch_id');
            $t->date('closed_business_date');$t->date('next_business_date');$t->timestamp('closed_at');
            $t->unsignedBigInteger('closed_by');$t->string('closed_by_name',191)->nullable();$t->string('notes',1000)->nullable();$t->date('business_date')->nullable();$t->timestamps();
            $t->unique(['business_id','branch_id','closed_business_date'],'branch_day_unique_close');
        });
        // Operational dates are additional metadata. Do not rewrite business_date, posted_at or historical amounts.
        foreach(['journals','payments','stock_movements'] as $table)Schema::table($table,function(Blueprint $t){$t->date('branch_business_date')->nullable();});
        Schema::table('stock_movements',function(Blueprint $t){$t->unsignedBigInteger('branch_id')->nullable()->index();});
        Schema::table('approval_requests',function(Blueprint $t){$t->text('execution_branch_dates')->nullable();});
    }
    public function down(): void {throw new RuntimeException('Forward-only operational day migration. Restore a coordinated backup.');}
};
