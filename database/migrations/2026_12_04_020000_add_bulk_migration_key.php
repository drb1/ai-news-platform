<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('wordpress_imports',function(Blueprint $t){$t->string('bulk_key',64)->nullable();$t->index(['website_id','bulk_key','id'],'wp_import_bulk_lookup');});
 }
 public function down():void{
  Schema::table('wordpress_imports',function(Blueprint $t){$t->dropIndex('wp_import_bulk_lookup');$t->dropColumn('bulk_key');});
 }
};
