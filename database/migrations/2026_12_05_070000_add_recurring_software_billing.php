<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('billing_orders',function(Blueprint $t){$t->string('stripe_subscription')->nullable()->unique();$t->boolean('cancel_at_period_end')->default(false);});
  Schema::create('software_billing_invoices',function(Blueprint $t){$t->id();$t->foreignId('billing_order_id')->constrained()->restrictOnDelete();$t->string('stripe_invoice')->unique();$t->unsignedInteger('amount_minor');$t->char('currency',3);$t->timestamp('period_start');$t->timestamp('period_end');$t->string('status',20);$t->timestamps();});
 }
 public function down():void{Schema::dropIfExists('software_billing_invoices');Schema::table('billing_orders',function(Blueprint $t){$t->dropUnique(['stripe_subscription']);$t->dropColumn(['stripe_subscription','cancel_at_period_end']);});}
};
