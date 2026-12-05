<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('publisher_backup_records',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->uuid('profile_uuid');$t->string('object_key',255);$t->unsignedBigInteger('bytes');$t->char('sha256',64);$t->char('manifest_sha256',64);$t->timestamps();$t->unique(['website_id','object_key']);
  });
 }
 public function down():void{Schema::dropIfExists('publisher_backup_records');}
};
