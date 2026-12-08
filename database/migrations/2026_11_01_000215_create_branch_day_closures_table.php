<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_day_closures', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('branch_id');
            $table->date('closed_business_date');
            $table->date('next_business_date');
            $table->timestamp('closed_at');
            $table->unsignedBigInteger('closed_by');
            $table->string('closed_by_name', 191)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->date('business_date')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'branch_id', 'closed_business_date'], 'branch_day_unique_close');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_day_closures');
    }
};
