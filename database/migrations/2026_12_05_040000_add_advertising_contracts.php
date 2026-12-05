<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('advertisements',function(Blueprint $t){$t->string('advertiser',200)->nullable();$t->char('contract_currency',3)->nullable();$t->unsignedBigInteger('contract_minor')->nullable();$t->string('contract_reference',100)->nullable();});}
 public function down():void{Schema::table('advertisements',fn(Blueprint $t)=>$t->dropColumn(['advertiser','contract_currency','contract_minor','contract_reference']));}
};
