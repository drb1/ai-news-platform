<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{Schema::table('articles',function(Blueprint $t){$t->boolean('is_demo')->default(false);$t->string('demo_media_type',16)->nullable();});}
 public function down():void{Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn(['is_demo','demo_media_type']));}
};
