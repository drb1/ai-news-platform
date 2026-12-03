<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('jobs',function(Blueprint $t){$t->id();$t->string('queue')->index();$t->longText('payload');$t->unsignedTinyInteger('attempts');$t->unsignedInteger('reserved_at')->nullable();$t->unsignedInteger('available_at');$t->unsignedInteger('created_at');});
  Schema::create('failed_jobs',function(Blueprint $t){$t->id();$t->string('uuid')->unique();$t->text('connection');$t->text('queue');$t->longText('payload');$t->longText('exception');$t->timestamp('failed_at')->useCurrent();});
  Schema::table('ai_usages',function(Blueprint $t){$t->unsignedInteger('input_tokens')->nullable();$t->unsignedInteger('output_tokens')->nullable();$t->unsignedInteger('duration_ms')->nullable();$t->string('model',100)->nullable();$t->string('error_code',80)->nullable();$t->index(['website_id','created_at','status'],'usage_daily_status');});
 }
 public function down():void{Schema::table('ai_usages',function(Blueprint $t){$t->dropIndex('usage_daily_status');$t->dropColumn(['input_tokens','output_tokens','duration_ms','model','error_code']);});Schema::dropIfExists('failed_jobs');Schema::dropIfExists('jobs');}
};