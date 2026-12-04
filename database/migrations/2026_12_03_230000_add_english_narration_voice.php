<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('publisher_ai_credentials',fn(Blueprint $t)=>$t->string('speech_voice_en',80)->nullable());}
 public function down():void{Schema::table('publisher_ai_credentials',fn(Blueprint $t)=>$t->dropColumn('speech_voice_en'));}
};
