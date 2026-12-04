<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration{
 public function up():void{
  Schema::create('staging_translation_budget',function(Blueprint $t){$t->unsignedInteger('id')->primary();$t->text('article_ids')->nullable();});
 }
 public function down():void{Schema::dropIfExists('staging_translation_budget');}
};
