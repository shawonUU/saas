<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authority_notification_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 50)->unique();
            $table->string('title', 110);
            $table->string('title_bn', 110);
            $table->string('message', 250);
            $table->string('message_bn', 250);
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authority_notification_templates');
    }
};
