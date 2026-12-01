<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void { Schema::create('audit_capture_probes',function(Blueprint $t){
    $t->id();$t->unsignedBigInteger('business_id')->nullable();$t->string('nonce',100)->unique();$t->date('business_date')->nullable();
    $t->timestamps();
 }); }
 public function down():void {Schema::dropIfExists('audit_capture_probes');}
};
