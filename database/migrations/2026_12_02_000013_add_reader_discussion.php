<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('articles',fn(Blueprint $t)=>$t->unsignedBigInteger('share_actions')->default(0));
  Schema::create('reader_comments',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->foreignId('article_id')->constrained()->cascadeOnDelete();$t->foreignId('reader_account_id')->constrained()->cascadeOnDelete();$t->foreignId('parent_id')->nullable()->constrained('reader_comments')->cascadeOnDelete();$t->text('body');$t->string('status',20)->default('pending');$t->timestamps();$t->index(['website_id','article_id','status'],'comment_article_status');});
 }
 public function down():void{Schema::dropIfExists('reader_comments');Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn('share_actions'));}
};