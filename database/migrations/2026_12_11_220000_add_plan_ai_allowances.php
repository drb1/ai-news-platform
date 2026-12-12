<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('plans',fn(Blueprint $t)=>$t->json('included_ai_daily')->nullable());
  Schema::table('global_ai_requests',function(Blueprint $t){
   $t->unsignedInteger('included_operations')->default(0);
   $t->index(['organisation_id','kind','created_at'],'gateway_daily_included_lookup');
  });
 }
 public function down():void{
  Schema::table('global_ai_requests',function(Blueprint $t){$t->dropIndex('gateway_daily_included_lookup');$t->dropColumn('included_operations');});
  Schema::table('plans',fn(Blueprint $t)=>$t->dropColumn('included_ai_daily'));
 }
};
