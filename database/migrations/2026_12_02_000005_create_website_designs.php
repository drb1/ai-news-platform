<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('website_designs',function(Blueprint $t){$t->id();$t->foreignId('website_id')->unique()->constrained()->restrictOnDelete();$t->json('draft');$t->json('published');$t->unsignedInteger('revision')->default(1);$t->timestamp('published_at')->nullable();$t->timestamps();});
  Schema::table('articles',function(Blueprint $t){$t->string('youtube_id',11)->nullable();});
 }
 public function down():void{Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn('youtube_id'));Schema::dropIfExists('website_designs');}
};