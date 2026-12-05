<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Additive only: existing business-wide defaults and order snapshots remain unchanged.
        if (!Schema::hasTable('branch_restaurant_pos_settings')) Schema::create('branch_restaurant_pos_settings', function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->index();$t->foreignId('branch_id')->constrained('branches');
            $t->string('kitchen_mode',12);$t->boolean('auto_send_to_kitchen');$t->string('default_service',12);
            $t->date('business_date')->nullable();$t->timestamps();$t->unique(['business_id','branch_id'],'branch_pos_settings_unique');
        });
        if (!Schema::hasTable('branch_pos_setting_requests')) Schema::create('branch_pos_setting_requests', function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->index();$t->foreignId('branch_id')->constrained('branches');$t->foreignId('requested_by');
            $t->string('mode',20);$t->text('before_data');$t->text('after_data');$t->unsignedBigInteger('pending_key')->nullable();
            $t->string('approval_status',20)->default('Pending');$t->foreignId('decided_by')->nullable();$t->timestamp('decided_at')->nullable();
            $t->date('business_date')->nullable();$t->timestamps();$t->unique(['business_id','pending_key'],'branch_pos_pending_unique');
        });
    }
    public function down(): void
    {
        throw new RuntimeException('Branch POS settings are forward-only; restore a coordinated database and source backup.');
    }
};
