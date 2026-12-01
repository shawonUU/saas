<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('approval_workflow_steps')) {
            throw new RuntimeException('Install the original approval workflow migration first.');
        }
        if (!Schema::hasColumn('approval_workflow_steps', 'approver_user_id')) {
            Schema::table('approval_workflow_steps', function (Blueprint $table): void {
                $table->unsignedBigInteger('approver_user_id')->nullable()->index('approval_step_approver_user_idx');
            });
        }
        // More than 255 steps must be supported by every stored step reference.
        Schema::table('approval_workflow_steps', fn (Blueprint $table) => $table->unsignedInteger('step_order')->change());
        Schema::table('approval_requests', fn (Blueprint $table) => $table->unsignedInteger('current_step')->default(1)->change());
        Schema::table('approval_decisions', fn (Blueprint $table) => $table->unsignedInteger('step_order')->change());

        // There is no safe way to guess which PERSON should replace an old role.
        // Stop creating new requests with old role rules. Existing Pending requests
        // retain their historical role-based decision path until resolved.
        DB::table('approval_workflows')->whereIn('id', function ($query) {
            $query->select('workflow_id')->from('approval_workflow_steps')->whereNull('approver_user_id');
        })->update(['is_enabled' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Never truncate step counters back to tinyint or silently discard assignees.
        // This migration intentionally requires a reviewed manual database rollback.
        throw new RuntimeException('User-based approval steps cannot be automatically rolled back without losing approver assignments.');
    }
};
