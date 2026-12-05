<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('publisher_ai_policies',function(Blueprint $t){$t->unsignedBigInteger('monthly_budget_minor')->nullable();$t->boolean('prepaid_required')->default(false);});
  Schema::table('global_ai_requests',function(Blueprint $t){$t->unsignedBigInteger('reserved_minor')->default(0);$t->boolean('prepaid_debit')->default(false);});
  Schema::create('gateway_credit_entries',function(Blueprint $t){$t->id();$t->foreignId('organisation_id')->constrained()->restrictOnDelete();$t->bigInteger('amount_minor');$t->string('reference',160)->unique();$t->string('reason',200);$t->timestamps();$t->index(['organisation_id','created_at']);});
 }
 public function down():void{Schema::dropIfExists('gateway_credit_entries');Schema::table('global_ai_requests',fn(Blueprint $t)=>$t->dropColumn(['reserved_minor','prepaid_debit']));Schema::table('publisher_ai_policies',fn(Blueprint $t)=>$t->dropColumn(['monthly_budget_minor','prepaid_required']));}
};
