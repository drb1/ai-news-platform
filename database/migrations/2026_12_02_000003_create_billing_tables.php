<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('billing_orders',function(Blueprint $t){
   $t->id();$t->uuid('reference')->unique();$t->foreignId('organisation_id')->constrained()->restrictOnDelete();
   $t->foreignId('user_id')->constrained()->restrictOnDelete();$t->foreignId('plan_id')->nullable()->constrained()->restrictOnDelete();
   $t->string('purpose',20);$t->string('period',16)->nullable();$t->char('currency',3);$t->unsignedInteger('amount_minor');$t->unsignedInteger('credits')->default(0);
   $t->string('status',24)->default('pending');$t->string('stripe_session')->nullable()->unique();$t->string('stripe_payment')->nullable()->unique();
   $t->boolean('test_mode')->default(true);$t->timestamp('paid_at')->nullable();$t->timestamps();$t->index(['organisation_id','status']);
  });
  Schema::create('ai_credit_entries',function(Blueprint $t){
   $t->id();$t->foreignId('organisation_id')->constrained()->restrictOnDelete();$t->bigInteger('units');$t->string('reference')->unique();
   $t->string('reason',40);$t->boolean('test_mode')->default(true);$t->timestamps();$t->index(['organisation_id','test_mode']);
  });
  Schema::create('publisher_ai_credentials',function(Blueprint $t){
   $t->id();$t->foreignId('organisation_id')->unique()->constrained()->restrictOnDelete();
   $t->text('openai_key')->nullable();$t->text('speech_key')->nullable();$t->string('speech_region')->nullable();$t->timestamps();
  });
 }
 public function down():void {Schema::dropIfExists('publisher_ai_credentials');Schema::dropIfExists('ai_credit_entries');Schema::dropIfExists('billing_orders');}
};
