<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('branch_variant_settings',function(Blueprint $t){$t->id();$t->foreignId('business_id')->index();$t->foreignId('branch_id')->constrained('branches');$t->foreignId('variant_id')->constrained('variants');$t->boolean('is_available')->default(true);$t->decimal('selling_price',12,2)->nullable();$t->date('business_date')->nullable();$t->timestamps();$t->unique(['business_id','branch_id','variant_id'],'branch_variant_unique');});
        Schema::create('branch_variant_requests',function(Blueprint $t){$t->id();$t->foreignId('business_id')->index();$t->foreignId('branch_id')->constrained('branches');$t->foreignId('variant_id')->constrained('variants');$t->foreignId('requested_by');$t->text('before_data');$t->text('after_data');$t->unsignedBigInteger('pending_key')->nullable();$t->string('approval_status',20)->default('Pending');$t->foreignId('decided_by')->nullable();$t->timestamp('decided_at')->nullable();$t->date('business_date')->nullable();$t->timestamps();$t->unique(['business_id','branch_id','pending_key'],'branch_variant_pending_unique');});
    }
    public function down(): void {throw new RuntimeException('Restore coordinated source and database backups to remove branch pricing.');}
};
