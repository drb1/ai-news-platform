<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration{
 public function up():void{
  Schema::table('articles',function(Blueprint $t){
   $t->index(['website_id','is_short','updated_at','id'],'articles_admin_updated_idx');
   $t->index(['website_id','is_short','status','updated_at','id'],'articles_admin_status_idx');
   $t->index(['website_id','user_id','is_short','updated_at','id'],'articles_admin_author_idx');
  });
  Schema::table('ai_usages',fn(Blueprint $t)=>$t->index(['website_id','article_id','source_hash','kind','id'],'ai_usages_admin_latest_idx'));
  Schema::table('editorial_events',fn(Blueprint $t)=>$t->index(['website_id','article_id','id'],'editorial_events_admin_recent_idx'));
  // Do not require elevated PostgreSQL extension privileges for a normal deploy.
  if(DB::connection()->getDriverName()==='pgsql'&&DB::selectOne("SELECT 1 FROM pg_opclass WHERE opcname='gin_trgm_ops' AND pg_opclass_is_visible(oid) LIMIT 1")){
   DB::statement('CREATE INDEX IF NOT EXISTS articles_admin_title_trgm_idx ON articles USING gin (title gin_trgm_ops)');
   DB::statement('CREATE INDEX IF NOT EXISTS media_assets_admin_name_trgm_idx ON media_assets USING gin (name gin_trgm_ops)');
  }
 }
 public function down():void{
  if(DB::connection()->getDriverName()==='pgsql'){
   DB::statement('DROP INDEX IF EXISTS articles_admin_title_trgm_idx');
   DB::statement('DROP INDEX IF EXISTS media_assets_admin_name_trgm_idx');
  }
  Schema::table('editorial_events',fn(Blueprint $t)=>$t->dropIndex('editorial_events_admin_recent_idx'));
  Schema::table('ai_usages',fn(Blueprint $t)=>$t->dropIndex('ai_usages_admin_latest_idx'));
  Schema::table('articles',function(Blueprint $t){foreach(['articles_admin_updated_idx','articles_admin_status_idx','articles_admin_author_idx'] as $name)$t->dropIndex($name);});
 }
};
