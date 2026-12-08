<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflow_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->unsignedBigInteger('workflow_id');
            $table->unsignedInteger('version_no');
            $table->longText('snapshot');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'workflow_id', 'version_no'], 'approval_workflow_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflow_versions');
    }
};
