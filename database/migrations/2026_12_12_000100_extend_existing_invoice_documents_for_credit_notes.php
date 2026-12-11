<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  Schema::table('commercial_invoice_documents',function(Blueprint $t){
   $t->unsignedInteger('document_sequence')->default(0);
   $t->string('original_invoice_number',40)->nullable();
   $t->string('refund_reference',128)->nullable()->unique('commercial_invoice_refund_unique');
  });
  // Retain uniqueness of original invoices while allowing immutable numbered
  // credit notes for separate verified refunds on the same invoice.
  foreach(Schema::getIndexes('commercial_invoice_documents') as $i){
   if($i['unique']&&!$i['primary']&&count($i['columns'])===2&&in_array('kind',$i['columns'],true)&&in_array('statement_id',$i['columns'],true))
    Schema::table('commercial_invoice_documents',fn(Blueprint $t)=>$t->dropUnique($i['name']));
  }
  Schema::table('commercial_invoice_documents',fn(Blueprint $t)=>$t->unique(['kind','statement_id','document_sequence'],'commercial_invoice_sequence_unique'));
 }
 public function down():void{
  if(DB::table('commercial_invoice_documents')->where('document_sequence','>',0)->exists())throw new RuntimeException('Preserve issued credit notes; rollback requires accounting review.');
  Schema::table('commercial_invoice_documents',function(Blueprint $t){
   $t->dropUnique('commercial_invoice_sequence_unique');$t->dropUnique('commercial_invoice_refund_unique');
   $t->dropColumn(['document_sequence','refund_reference','original_invoice_number']);$t->unique(['kind','statement_id'],'commercial_invoice_kind_statement_unique');
  });
 }
};
