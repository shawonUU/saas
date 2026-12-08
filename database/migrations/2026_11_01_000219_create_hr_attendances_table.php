<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->foreignId('employee_id')->constrained('hr_employees');
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('attendance_date');
            $table->date('active_date')->nullable();
            $table->string('employee_code', 40);
            $table->string('employee_name', 150);
            $table->string('attendance_status', 20);
            $table->string('notes', 500)->nullable();
            $table->foreignId('requested_by')->constrained('business_users');
            $table->string('approval_status', 20)->default('Pending');
            $table->foreignId('approved_by')->nullable()->constrained('business_users');
            $table->timestamp('approved_at')->nullable();
            $table->date('business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'employee_id', 'active_date'], 'hr_attendance_daily_unique');
            $table->index(['business_id', 'branch_id', 'attendance_date'], 'hr_attendance_branch_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_attendances');
    }
};
