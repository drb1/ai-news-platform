<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('websites',function(Blueprint $t){$t->json('publisher_profile')->nullable();$t->boolean('auto_translation')->default(false);$t->unsignedTinyInteger('translation_daily_limit')->default(5);});Schema::table('articles',function(Blueprint $t){$t->boolean('is_short')->default(false);$t->index(['website_id','is_short','status'],'shorts_status');});}
 public function down():void{Schema::table('articles',function(Blueprint $t){$t->dropIndex('shorts_status');$t->dropColumn('is_short');});Schema::table('websites',fn(Blueprint $t)=>$t->dropColumn(['publisher_profile','auto_translation','translation_daily_limit']));}
};