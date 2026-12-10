<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{
  Schema::create('cdn_settings',function(Blueprint $t){$t->id();$t->string('zone_id',32);$t->text('token');$t->string('zone_name');$t->string('origin_ipv4',45)->nullable();$t->boolean('auto_dns')->default(false);$t->timestamps();});
  Schema::create('cdn_purges',function(Blueprint $t){$t->id();$t->string('prefix',255)->unique();$t->string('generation',32);$t->unsignedInteger('attempts')->default(0);$t->timestamp('due_at')->index();$t->string('last_error')->nullable();$t->timestamps();});
 }
 public function down():void{Schema::dropIfExists('cdn_purges');Schema::dropIfExists('cdn_settings');}
};
