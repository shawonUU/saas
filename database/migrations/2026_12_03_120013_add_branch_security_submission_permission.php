<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasColumn('approval_requests','submission_permission'))Schema::table('approval_requests',fn(Blueprint $t)=>$t->string('submission_permission',10)->nullable());
    }
    public function down(): void {throw new RuntimeException('Restore coordinated database/source backups; approval permission history must not be dropped.');}
};
