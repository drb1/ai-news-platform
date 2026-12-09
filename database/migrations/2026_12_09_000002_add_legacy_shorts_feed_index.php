<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
 public function up():void{
  Schema::table('articles',fn(Blueprint $t)=>$t->index(['website_id','status','demo_media_type','published_at','id'],'articles_legacy_shorts_feed_idx'));
 }
 public function down():void{
  Schema::table('articles',fn(Blueprint $t)=>$t->dropIndex('articles_legacy_shorts_feed_idx'));
 }
};
