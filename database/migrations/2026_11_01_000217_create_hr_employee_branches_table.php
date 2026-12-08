<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employee_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->foreignId('employee_id')->constrained('hr_employees');
            $table->foreignId('branch_id')->constrained('branches');
            $table->date('business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'employee_id', 'branch_id'], 'hr_employee_branch_unique');
            $table->index(['business_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_branches');
    }
};
