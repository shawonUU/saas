<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employee_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->foreignId('employee_id')->constrained('hr_employees');
            $table->foreignId('primary_branch_id')->constrained('branches');
            $table->string('operation', 10);
            $table->text('before_data');
            $table->text('after_data');
            $table->foreignId('requested_by')->constrained('business_users');
            $table->unsignedBigInteger('pending_key')->nullable();
            $table->string('approval_status', 20)->default('Pending');
            $table->foreignId('decided_by')->nullable()->constrained('business_users');
            $table->timestamp('decided_at')->nullable();
            $table->date('business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'pending_key'], 'hr_employee_pending_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_requests');
    }
};
