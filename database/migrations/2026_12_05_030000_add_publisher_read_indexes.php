<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('articles',function(Blueprint $t){
   $t->index(['website_id','status','is_demo','featured','published_at','id'],'articles_home_feed_idx');
   $t->index(['website_id','category_id','status','published_at','id'],'articles_category_feed_idx');
   $t->index(['website_id','status','views','id'],'articles_popular_idx');
   $t->index(['website_id','status','is_short','published_at','id'],'articles_shorts_idx');
  });
  Schema::table('ai_outputs',fn(Blueprint $t)=>$t->index(['website_id','kind','article_id','source_hash','approved_at'],'ai_outputs_edition_idx'));
  Schema::table('ai_usages',fn(Blueprint $t)=>$t->index(['website_id','kind','created_at'],'ai_usages_daily_idx'));
  Schema::table('reader_comments',fn(Blueprint $t)=>$t->index(['website_id','article_id','status','id'],'reader_comments_public_idx'));
 }
 public function down():void{
  Schema::table('articles',function(Blueprint $t){foreach(['articles_home_feed_idx','articles_category_feed_idx','articles_popular_idx','articles_shorts_idx'] as $name)$t->dropIndex($name);});
  Schema::table('ai_outputs',fn(Blueprint $t)=>$t->dropIndex('ai_outputs_edition_idx'));
  Schema::table('ai_usages',fn(Blueprint $t)=>$t->dropIndex('ai_usages_daily_idx'));
  Schema::table('reader_comments',fn(Blueprint $t)=>$t->dropIndex('reader_comments_public_idx'));
 }
};
