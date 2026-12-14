<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('custom_domain_connections',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->unique()->constrained('websites')->restrictOnDelete();
   $t->string('hostname',253)->unique();$t->string('previous_host',253)->unique();$t->string('www_host',253)->nullable()->unique();
   $t->string('token',48);$t->string('status',32)->default('waiting_txt');
   $t->timestamp('verified_at')->nullable();$t->timestamp('tls_verified_at')->nullable();$t->timestamp('checked_at')->nullable();$t->timestamps();
  });
 }
 public function down():void{Schema::dropIfExists('custom_domain_connections');}
};
