<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('remote_releases',function(Blueprint $t){
   $t->id();$t->string('version',100)->unique();$t->string('image',255)->unique();$t->boolean('rollback_safe')->default(false);$t->boolean('available')->default(true);$t->timestamps();
  });
  Schema::table('remote_servers',function(Blueprint $t){
   $t->foreignId('desired_release_id')->nullable()->constrained('remote_releases')->restrictOnDelete();
   $t->unsignedBigInteger('operation_revision')->default(0);$t->json('desired_config')->nullable();$t->json('operation_report')->nullable();
  });
 }
 public function down():void{
  Schema::table('remote_servers',function(Blueprint $t){$t->dropConstrainedForeignId('desired_release_id');$t->dropColumn(['operation_revision','desired_config','operation_report']);});
  Schema::dropIfExists('remote_releases');
 }
};
