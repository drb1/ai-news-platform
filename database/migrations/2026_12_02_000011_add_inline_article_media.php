<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('articles',fn(Blueprint $t)=>$t->json('inline_media')->nullable());}
 public function down():void{Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn('inline_media'));}
};