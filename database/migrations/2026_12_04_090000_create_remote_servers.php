<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('remote_servers',function(Blueprint $t){
   $t->id();$t->uuid('installation_id')->unique();$t->string('name',150);$t->char('token_hash',64);$t->boolean('enabled')->default(true);
   $t->timestamp('last_seen_at')->nullable();$t->json('metrics')->nullable();$t->string('version',100)->nullable();$t->timestamps();
  });
  Schema::table('websites',function(Blueprint $t){$t->foreignId('remote_server_id')->nullable()->unique()->constrained('remote_servers')->restrictOnDelete();});
 }
 public function down():void{Schema::table('websites',function(Blueprint $t){$t->dropConstrainedForeignId('remote_server_id');});Schema::dropIfExists('remote_servers');}
};
