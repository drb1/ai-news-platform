<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('hosting_autopay_mandates',function(Blueprint $t){
   $t->id();$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->string('kind',12);$t->unsignedBigInteger('service_id');$t->uuid('reference')->unique();$t->boolean('test_mode');$t->unsignedBigInteger('amount_pence');$t->string('interval',12);$t->date('first_period');$t->string('state',20);$t->timestamp('consented_at');$t->string('stripe_customer',255)->nullable();$t->string('stripe_session',255)->nullable()->unique();$t->string('stripe_method',255)->nullable();$t->timestamps();$t->index(['customer_account_id','kind','service_id','test_mode','state']);
  });
  Schema::table('hosting_payment_attempts',function(Blueprint $t){$t->string('method',16)->default('checkout');$t->foreignId('hosting_autopay_mandate_id')->nullable()->constrained()->restrictOnDelete();});
 }
 public function down():void{Schema::table('hosting_payment_attempts',function(Blueprint $t){$t->dropConstrainedForeignId('hosting_autopay_mandate_id');$t->dropColumn('method');});Schema::dropIfExists('hosting_autopay_mandates');}
};
