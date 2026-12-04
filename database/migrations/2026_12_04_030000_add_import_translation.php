<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration{
 public function up():void{
  Schema::table('articles',function(Blueprint $t){$t->boolean('import_translation')->default(false);$t->index(['website_id','import_translation','id'],'article_import_translation');});
  // Previously committed WordPress/portable editorial imports also receive a first translation.
  DB::table('articles')->whereNotNull('legacy_id')->whereNotNull('legacy_data')->update(['import_translation'=>true]);
 }
 public function down():void{Schema::table('articles',function(Blueprint $t){$t->dropIndex('article_import_translation');$t->dropColumn('import_translation');});}
};
