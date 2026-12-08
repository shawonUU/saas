<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses');
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('name_bn', 150)->nullable();
            $table->string('designation', 150)->nullable();
            $table->foreignId('primary_branch_id')->constrained('branches');
            $table->foreignId('business_user_id')->nullable()->constrained('business_users');
            $table->boolean('is_active')->default(false);
            $table->string('approval_status', 20)->default('Pending');
            $table->foreignId('created_by')->constrained('business_users');
            $table->foreignId('approved_by')->nullable()->constrained('business_users');
            $table->timestamp('approved_at')->nullable();
            $table->date('business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'code'], 'hr_employee_code_unique');
            $table->unique(['business_id', 'business_user_id'], 'hr_employee_login_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employees');
    }
};
