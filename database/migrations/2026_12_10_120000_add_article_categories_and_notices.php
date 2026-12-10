<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{
  Schema::table('articles',fn(Blueprint $t)=>$t->json('additional_category_ids')->nullable());
  Schema::create('website_notices',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();
   $t->foreignId('media_asset_id')->nullable()->constrained()->nullOnDelete();
   $t->string('title',200);$t->text('body')->nullable();$t->string('video_url',2048)->nullable();$t->string('link_url',2048)->nullable();
   $t->unsignedInteger('rank')->default(1);$t->boolean('active')->default(false);$t->timestamp('starts_at')->nullable();$t->timestamp('ends_at')->nullable();$t->timestamps();
   $t->index(['website_id','active','rank']);
  });
 }
 public function down():void{Schema::dropIfExists('website_notices');Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn('additional_category_ids'));}
};
