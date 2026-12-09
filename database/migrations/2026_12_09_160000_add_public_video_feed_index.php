<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration{
 public function up():void{
  if(DB::connection()->getDriverName()!=='pgsql')return;
  DB::statement('CREATE INDEX articles_public_video_feed_idx ON articles (website_id, status, published_at DESC, id DESC) WHERE youtube_id IS NOT NULL');
 }
 public function down():void{
  if(DB::connection()->getDriverName()!=='pgsql')return;
  DB::statement('DROP INDEX IF EXISTS articles_public_video_feed_idx');
 }
};
