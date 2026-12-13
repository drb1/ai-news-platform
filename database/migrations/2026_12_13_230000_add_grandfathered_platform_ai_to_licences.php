<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('licences',fn(Blueprint $t)=>$t->boolean('grandfathered_platform_ai')->default(false));}
 public function down():void{Schema::table('licences',fn(Blueprint $t)=>$t->dropColumn('grandfathered_platform_ai'));}
};
