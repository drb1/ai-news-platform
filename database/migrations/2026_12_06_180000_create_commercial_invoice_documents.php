<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('commercial_invoice_documents',function(Blueprint $t){$t->id();$t->string('kind',12);$t->unsignedBigInteger('statement_id');$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->string('supplier_name',200);$t->text('supplier_address');$t->string('supplier_email',254);$t->string('customer_name',200);$t->text('customer_address');$t->date('issued_on');$t->date('period_start');$t->date('period_end');$t->unsignedBigInteger('amount_pence');$t->timestamp('created_at');$t->unique(['kind','statement_id']);$t->index(['customer_account_id','id']);});
 }
 public function down():void{Schema::dropIfExists('commercial_invoice_documents');}
};
