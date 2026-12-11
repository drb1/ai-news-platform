<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('global_ai_requests',function(Blueprint $t){
   $t->boolean('historical_batch')->default(false);
   $t->index(['organisation_id','historical_batch','created_at'],'global_ai_batch_lane_date_idx');
  });
  Schema::table('ai_usages',function(Blueprint $t){
   $t->boolean('historical_batch')->default(false);
   $t->index(['website_id','historical_batch','created_at'],'ai_usages_batch_lane_date_idx');
  });
 }
 public function down():void{
  Schema::table('ai_usages',function(Blueprint $t){$t->dropIndex('ai_usages_batch_lane_date_idx');$t->dropColumn('historical_batch');});
  Schema::table('global_ai_requests',function(Blueprint $t){$t->dropIndex('global_ai_batch_lane_date_idx');$t->dropColumn('historical_batch');});
 }
};
