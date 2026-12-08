<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->string('scope_key', 80);
            $table->unsignedBigInteger('module_id');
            $table->unsignedBigInteger('menu_id')->nullable();
            $table->unsignedBigInteger('child_menu_id')->nullable();
            $table->string('name', 160);
            $table->boolean('is_enabled')->default(false);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'scope_key'], 'approval_business_scope_unique');
            $table->string('action_key', 100)->nullable();
            $table->unsignedInteger('priority')->default(100);
            $table->text('conditions')->nullable();
            $table->unsignedInteger('sla_hours')->default(0);
            $table->unsignedInteger('version_no')->default(1);
            $table->index(['business_id', 'action_key', 'is_enabled'], 'approval_action_policy_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflows');
    }
};
