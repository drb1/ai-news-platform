<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('reader_accounts',fn(Blueprint $t)=>$t->string('avatar_url',2048)->nullable());
  Schema::table('reader_comments',function(Blueprint $t){$t->timestamp('review_notified_at')->nullable();$t->unsignedSmallInteger('screen_attempts')->default(0);$t->timestamp('screen_attempted_at')->nullable();$t->index(['website_id','status','screen_attempted_at'],'comment_screen_queue');});
  Schema::create('reader_comment_reactions',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->foreignId('reader_comment_id')->constrained()->cascadeOnDelete();$t->foreignId('reader_account_id')->constrained()->cascadeOnDelete();$t->string('reaction',8);$t->timestamps();$t->unique(['reader_comment_id','reader_account_id'],'comment_reader_reaction');$t->index(['website_id','reader_comment_id','reaction'],'comment_reaction_counts');});
 }
 public function down():void{
  Schema::dropIfExists('reader_comment_reactions');
  Schema::table('reader_comments',function(Blueprint $t){$t->dropIndex('comment_screen_queue');$t->dropColumn(['review_notified_at','screen_attempts','screen_attempted_at']);});
  Schema::table('reader_accounts',fn(Blueprint $t)=>$t->dropColumn('avatar_url'));
 }
};