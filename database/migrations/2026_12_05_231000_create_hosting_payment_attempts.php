<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::create('hosting_payment_attempts',function(Blueprint $t){
  $t->id();$t->uuid('reference')->unique();$t->string('kind',12);$t->unsignedBigInteger('invoice_id');$t->unsignedBigInteger('amount_pence');$t->boolean('test_mode');
  $t->string('state',20)->default('submitted');$t->string('stripe_session',255)->nullable()->unique();$t->string('stripe_payment',255)->nullable()->unique();$t->timestamps();
  $t->unique(['kind','invoice_id','test_mode']);
 });}
 public function down():void{Schema::dropIfExists('hosting_payment_attempts');}
};
