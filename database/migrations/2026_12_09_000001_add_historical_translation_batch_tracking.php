<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('ai_usages',function(Blueprint $t){
   $t->uuid('batch_group')->nullable();
   $t->string('provider_batch_id',100)->nullable();
   $t->string('provider_input_file_id',100)->nullable();
   $t->char('batch_key_digest',64)->nullable();
   $t->unsignedInteger('batch_reserved_tokens')->nullable();
   $t->unsignedInteger('batch_revision')->nullable();
   $t->index(['website_id','batch_group'],'usage_translation_batch');
  });
 }
 public function down():void{
  Schema::table('ai_usages',function(Blueprint $t){
   $t->dropIndex('usage_translation_batch');
   $t->dropColumn(['batch_group','provider_batch_id','provider_input_file_id','batch_key_digest','batch_reserved_tokens','batch_revision']);
  });
 }
};
