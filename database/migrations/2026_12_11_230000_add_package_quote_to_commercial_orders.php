<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('commercial_orders',function(Blueprint $t){
   $t->json('package_quote')->nullable();
   $t->foreignId('provisioned_organisation_id')->nullable()->constrained('organisations')->restrictOnDelete();
   $t->unique('provisioned_organisation_id');
  });
 }
 public function down():void{
  Schema::table('commercial_orders',function(Blueprint $t){
   $t->dropUnique(['provisioned_organisation_id']);
   $t->dropConstrainedForeignId('provisioned_organisation_id');
   $t->dropColumn('package_quote');
  });
 }
};
