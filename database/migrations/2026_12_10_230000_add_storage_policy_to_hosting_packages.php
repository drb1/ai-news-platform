<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('hosting_packages',fn(Blueprint $t)=>$t->json('storage_policy')->nullable());Schema::table('hosting_contracts',fn(Blueprint $t)=>$t->json('storage_policy')->nullable());}
 public function down():void{Schema::table('hosting_contracts',fn(Blueprint $t)=>$t->dropColumn('storage_policy'));Schema::table('hosting_packages',fn(Blueprint $t)=>$t->dropColumn('storage_policy'));}
};
