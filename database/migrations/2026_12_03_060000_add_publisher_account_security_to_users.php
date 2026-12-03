<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{Schema::table('users',function(Blueprint $t){$t->boolean('must_change_password')->default(false);$t->boolean('password_setup_pending')->default(false);$t->timestamp('suspended_at')->nullable();$t->timestamp('last_login_at')->nullable();$t->unsignedBigInteger('session_version')->default(0);});}
 public function down():void{Schema::table('users',fn(Blueprint $t)=>$t->dropColumn(['must_change_password','password_setup_pending','suspended_at','last_login_at','session_version']));}
};