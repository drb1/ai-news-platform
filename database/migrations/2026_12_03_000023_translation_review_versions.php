<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('articles',fn(Blueprint $t)=>$t->json('retained_translation')->nullable());Schema::table('ai_outputs',fn(Blueprint $t)=>$t->json('pending_payload')->nullable());}
 public function down():void{Schema::table('ai_outputs',fn(Blueprint $t)=>$t->dropColumn('pending_payload'));Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn('retained_translation'));}
};