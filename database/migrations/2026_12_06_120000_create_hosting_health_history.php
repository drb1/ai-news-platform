<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('hosting_health_samples',function(Blueprint $t){$t->id();$t->string('scope',80);$t->timestamp('sampled_at');$t->boolean('database_healthy')->nullable();$t->unsignedBigInteger('disk_free')->nullable();$t->unsignedBigInteger('disk_total')->nullable();$t->unsignedBigInteger('memory_current')->nullable();$t->unsignedBigInteger('memory_limit')->nullable();$t->unsignedInteger('queue_pending')->nullable();$t->unsignedInteger('queue_failed')->nullable();$t->boolean('heartbeat_fresh')->nullable();$t->unique(['scope','sampled_at']);$t->index('sampled_at');});
  Schema::table('hosting_alerts',fn(Blueprint $t)=>$t->timestamp('notified_at')->nullable());
  Schema::create('hosting_backup_runs',function(Blueprint $t){$t->id();$t->string('archive',100)->unique();$t->char('sha256',64);$t->unsignedBigInteger('bytes');$t->boolean('offsite_verified')->default(false);$t->timestamp('captured_at');$t->timestamp('restore_verified_at')->nullable();$t->timestamps();});
 }
 public function down():void{Schema::dropIfExists('hosting_backup_runs');Schema::table('hosting_alerts',fn(Blueprint $t)=>$t->dropColumn('notified_at'));Schema::dropIfExists('hosting_health_samples');}
};
