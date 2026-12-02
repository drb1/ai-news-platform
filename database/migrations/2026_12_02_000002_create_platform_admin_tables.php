<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('plan_prices',function(Blueprint $t){
   $t->id(); $t->foreignId('plan_id')->constrained()->restrictOnDelete();
   $t->char('currency',3); $t->string('period',16); $t->unsignedInteger('amount_minor');
   $t->timestamps(); $t->unique(['plan_id','currency','period']);
  });
  Schema::create('platform_audits',function(Blueprint $t){
   $t->id(); $t->foreignId('user_id')->constrained()->restrictOnDelete();
   $t->string('action'); $t->string('subject_type'); $t->unsignedBigInteger('subject_id');
   $t->json('details'); $t->timestamps(); $t->index(['subject_type','subject_id']);
  });
 }
 public function down():void {Schema::dropIfExists('platform_audits');Schema::dropIfExists('plan_prices');}
};
