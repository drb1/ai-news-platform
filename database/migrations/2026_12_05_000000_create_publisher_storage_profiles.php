<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('publisher_storage_profiles',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->uuid('uuid')->unique();$t->string('purpose',12);$t->string('provider',20);$t->string('bucket',100);$t->string('region',40);$t->string('account',32)->nullable();$t->text('credentials');$t->timestamps();
  });
 }
 public function down():void{Schema::dropIfExists('publisher_storage_profiles');}
};
