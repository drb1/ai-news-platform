<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('reader_comments',fn(Blueprint $t)=>$t->json('ai_screen')->nullable());}
 public function down():void{Schema::table('reader_comments',fn(Blueprint $t)=>$t->dropColumn('ai_screen'));}
};