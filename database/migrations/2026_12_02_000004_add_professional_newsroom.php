<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{
  Schema::table('articles',function(Blueprint $t){
   $t->string('body_format',16)->default('plain');
   $t->unsignedInteger('revision')->default(1);
   $t->timestamp('scheduled_at')->nullable();
   $t->string('seo_description',320)->nullable();
   $t->index(['website_id','status','scheduled_at']);
  });
  Schema::create('media_assets',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();
   $t->string('path')->unique();$t->string('name');$t->string('alt_text')->nullable();$t->string('credit')->nullable();$t->timestamps();
   $t->unique(['website_id','id']);
  });
  Schema::create('advertisements',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->unsignedBigInteger('media_asset_id');
   $t->foreign(['website_id','media_asset_id'])->references(['website_id','id'])->on('media_assets')->restrictOnDelete();
   $t->string('name');$t->string('placement',30);$t->string('destination',2048);$t->timestamp('starts_at');$t->timestamp('ends_at')->nullable();
   $t->boolean('active')->default(false);$t->timestamps();$t->index(['website_id','placement','active']);
  });
  Schema::create('editorial_events',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->unsignedBigInteger('article_id');
   $t->foreign(['website_id','article_id'])->references(['website_id','id'])->on('articles')->restrictOnDelete();
   $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();$t->string('action');$t->string('from_status')->nullable();$t->string('to_status');$t->unsignedInteger('revision');$t->timestamps();
  });
 }
 public function down():void{
  Schema::dropIfExists('editorial_events');Schema::dropIfExists('advertisements');Schema::dropIfExists('media_assets');
  Schema::table('articles',function(Blueprint $t){$t->dropIndex(['website_id','status','scheduled_at']);$t->dropColumn(['body_format','revision','scheduled_at','seo_description']);});
 }
};
