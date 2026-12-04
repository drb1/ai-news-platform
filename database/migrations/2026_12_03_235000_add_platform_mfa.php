<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('users',function(Blueprint $t){$t->text('platform_totp_secret')->nullable();$t->unsignedBigInteger('platform_totp_step')->nullable();});}
 public function down():void{Schema::table('users',fn(Blueprint $t)=>$t->dropColumn(['platform_totp_secret','platform_totp_step']));}
};
