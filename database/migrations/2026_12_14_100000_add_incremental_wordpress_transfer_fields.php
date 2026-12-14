<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('wordpress_transfers',function(Blueprint $t){
   $t->unsignedBigInteger('incremental_baseline')->nullable();
   $t->string('incremental_fallback',100)->nullable();
  });
 }
 public function down():void{
  Schema::table('wordpress_transfers',fn(Blueprint $t)=>$t->dropColumn(['incremental_baseline','incremental_fallback']));
 }
};
