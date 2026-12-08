<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_day_closures', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->date('closed_business_date');
            $table->date('next_business_date');
            $table->timestamp('closed_at');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->string('closed_by_name', 191)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'closed_business_date'], 'business_day_unique_close');
            $table->index(['business_id', 'closed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_day_closures');
    }
};
