<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('websites',function(Blueprint $t){$t->json('social_links')->nullable();$t->text('integration_secrets')->nullable();});}
 public function down():void{Schema::table('websites',fn(Blueprint $t)=>$t->dropColumn(['social_links','integration_secrets']));}
};