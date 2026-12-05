<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_employees',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses');$t->string('code',40);$t->string('name',150);$t->string('name_bn',150)->nullable();$t->string('designation',150)->nullable();$t->foreignId('primary_branch_id')->constrained('branches');$t->foreignId('business_user_id')->nullable()->constrained('business_users');$t->boolean('is_active')->default(false);$t->string('approval_status',20)->default('Pending');$t->foreignId('created_by')->constrained('business_users');$t->foreignId('approved_by')->nullable()->constrained('business_users');$t->timestamp('approved_at')->nullable();$t->date('business_date')->nullable();$t->timestamps();$t->unique(['business_id','code'],'hr_employee_code_unique');$t->unique(['business_id','business_user_id'],'hr_employee_login_unique');
        });
        Schema::create('hr_employee_branches',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses');$t->foreignId('employee_id')->constrained('hr_employees');$t->foreignId('branch_id')->constrained('branches');$t->date('business_date')->nullable();$t->timestamps();$t->unique(['business_id','employee_id','branch_id'],'hr_employee_branch_unique');$t->index(['business_id','branch_id']);
        });
        Schema::create('hr_employee_requests',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses');$t->foreignId('employee_id')->constrained('hr_employees');$t->foreignId('primary_branch_id')->constrained('branches');$t->string('operation',10);$t->text('before_data');$t->text('after_data');$t->foreignId('requested_by')->constrained('business_users');$t->unsignedBigInteger('pending_key')->nullable();$t->string('approval_status',20)->default('Pending');$t->foreignId('decided_by')->nullable()->constrained('business_users');$t->timestamp('decided_at')->nullable();$t->date('business_date')->nullable();$t->timestamps();$t->unique(['business_id','pending_key'],'hr_employee_pending_unique');
        });
        Schema::create('hr_attendances',function(Blueprint $t){
            $t->id();$t->foreignId('business_id')->constrained('businesses');$t->foreignId('employee_id')->constrained('hr_employees');$t->foreignId('branch_id')->constrained('branches');$t->date('attendance_date');$t->date('active_date')->nullable();$t->string('employee_code',40);$t->string('employee_name',150);$t->string('attendance_status',20);$t->string('notes',500)->nullable();$t->foreignId('requested_by')->constrained('business_users');$t->string('approval_status',20)->default('Pending');$t->foreignId('approved_by')->nullable()->constrained('business_users');$t->timestamp('approved_at')->nullable();$t->date('business_date')->nullable();$t->timestamps();$t->unique(['business_id','employee_id','active_date'],'hr_attendance_daily_unique');$t->index(['business_id','branch_id','attendance_date'],'hr_attendance_branch_date');
        });
    }
    public function down(): void {throw new RuntimeException('Restore coordinated database and source backups to remove the HR branch integration.');}
};
