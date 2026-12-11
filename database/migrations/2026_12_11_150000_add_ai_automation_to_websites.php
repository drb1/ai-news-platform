<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('websites',fn(Blueprint $t)=>$t->json('ai_automation')->nullable());}
 public function down():void{Schema::table('websites',fn(Blueprint $t)=>$t->dropColumn('ai_automation'));}
};
