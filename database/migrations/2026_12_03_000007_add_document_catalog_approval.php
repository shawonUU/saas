<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('catalog_change_requests',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $t->string('scope',24);$t->string('operation',12);$t->unsignedBigInteger('record_id')->nullable();
            $t->unsignedBigInteger('requested_by');$t->longText('before_data');$t->longText('after_data');
            $t->string('target_hash',64);$t->string('pending_key',120)->nullable();
            $t->string('approval_status',20)->default('Pending');$t->string('posting_status',20)->default('not_posted');
            $t->unsignedBigInteger('decided_by')->nullable();$t->timestamp('decided_at')->nullable();$t->date('posting_business_date')->nullable();
            $t->timestamps();$t->unique(['business_id','pending_key'],'catalog_pending_unique');
            $t->index(['business_id','scope','record_id','approval_status'],'catalog_target_index');
        });
    }
    public function down(): void {
        if(Schema::hasTable('catalog_change_requests') && \Illuminate\Support\Facades\DB::table('catalog_change_requests')->exists())throw new \RuntimeException('Catalog approval history exists; refusing destructive rollback.');
        Schema::dropIfExists('catalog_change_requests');
    }
};
