<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('articles',function(Blueprint $t){$t->unsignedBigInteger('views')->default(0);$t->index(['website_id','status','published_at'],'news_public_time');$t->index(['website_id','category_id','status','published_at'],'news_category_time');});
  Schema::table('advertisements',function(Blueprint $t){$t->unsignedBigInteger('impressions')->default(0);$t->unsignedBigInteger('clicks')->default(0);$t->index(['website_id','placement','active'],'ads_placement_active');});
 }
 public function down():void{
  Schema::table('articles',function(Blueprint $t){$t->dropIndex('news_public_time');$t->dropIndex('news_category_time');$t->dropColumn('views');});
  Schema::table('advertisements',function(Blueprint $t){$t->dropIndex('ads_placement_active');$t->dropColumn(['impressions','clicks']);});
 }
};