<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('licences',fn(Blueprint $t)=>$t->timestamp('billing_grace_until')->nullable());}
 public function down():void{Schema::table('licences',fn(Blueprint $t)=>$t->dropColumn('billing_grace_until'));}
};
