<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::create('hosting_return_records',function(Blueprint $t){
  $t->id();$t->foreignId('publisher_site_id')->constrained('websites')->restrictOnDelete();$t->foreignId('remote_server_id')->constrained()->restrictOnDelete();
  $t->char('manifest_sha256',64);$t->unsignedInteger('rows_imported');$t->unsignedInteger('files_imported');$t->timestamps();
  $t->unique(['publisher_site_id','manifest_sha256']);
 });}
 public function down():void{Schema::dropIfExists('hosting_return_records');}
};
