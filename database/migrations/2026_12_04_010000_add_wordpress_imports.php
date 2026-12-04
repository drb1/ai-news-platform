<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('articles',fn(Blueprint $t)=>$t->json('legacy_data')->nullable());
  Schema::table('reader_comments',function(Blueprint $t){$t->unsignedBigInteger('legacy_id')->nullable();$t->unsignedBigInteger('legacy_parent_id')->nullable();$t->unique(['website_id','legacy_id'],'legacy_reader_comment');});
  Schema::create('wordpress_imports',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->string('status',20)->default('ready');$t->unsignedInteger('total');$t->unsignedInteger('processed')->default(0);$t->unsignedInteger('imported')->default(0);$t->unsignedInteger('skipped')->default(0);$t->unsignedInteger('failed')->default(0);$t->boolean('publish')->default(false);$t->boolean('allow_missing_media')->default(false);$t->longText('payload')->nullable();$t->json('report');$t->string('media_zip')->nullable();$t->timestamps();});
 }
 public function down():void{
  Schema::dropIfExists('wordpress_imports');
  Schema::table('reader_comments',function(Blueprint $t){$t->dropUnique('legacy_reader_comment');$t->dropColumn(['legacy_id','legacy_parent_id']);});
  Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn('legacy_data'));
 }
};
