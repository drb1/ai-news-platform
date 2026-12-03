<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::create('editor_recoveries',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->unsignedBigInteger('article_key');$t->longText('payload');$t->timestamp('updated_at');$t->unique(['website_id','user_id','article_key']);$t->index('updated_at');});}
 public function down():void{Schema::dropIfExists('editor_recoveries');}
};