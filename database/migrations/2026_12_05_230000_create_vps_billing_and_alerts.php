<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('hosting_allocations',function(Blueprint $t){$t->string('billing_interval',10)->default('monthly');$t->date('next_bill_on')->nullable();});
  Schema::create('hosting_vps_invoices',function(Blueprint $t){
   $t->id();$t->foreignId('hosting_allocation_id')->constrained()->restrictOnDelete();$t->date('period_start');$t->date('period_end');$t->unsignedBigInteger('amount_pence');$t->string('state',10)->default('open');$t->string('payment_reference',150)->nullable();$t->timestamp('paid_at')->nullable();$t->timestamps();
   $t->unique(['hosting_allocation_id','period_start']);
  });
  Schema::create('hosting_alerts',function(Blueprint $t){
   $t->id();$t->string('scope',80);$t->string('code',80);$t->string('severity',10);$t->string('message',255);$t->timestamp('first_seen_at');$t->timestamp('last_seen_at');$t->timestamp('resolved_at')->nullable();$t->timestamps();$t->unique(['scope','code']);
  });
 }
 public function down():void{Schema::dropIfExists('hosting_alerts');Schema::dropIfExists('hosting_vps_invoices');Schema::table('hosting_allocations',fn(Blueprint $t)=>$t->dropColumn(['billing_interval','next_bill_on']));}
};
