<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('hosting_payment_attempts',function(Blueprint $t){
  $t->dropUnique(['kind','invoice_id','test_mode']);$t->index(['kind','invoice_id','test_mode','state'],'hosting_attempt_statement_state');
 });}
 public function down():void{Schema::table('hosting_payment_attempts',function(Blueprint $t){
  $t->dropIndex('hosting_attempt_statement_state');$t->unique(['kind','invoice_id','test_mode']);
 });}
};
