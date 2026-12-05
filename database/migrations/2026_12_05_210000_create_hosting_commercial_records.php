<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('hosting_packages',function(Blueprint $t){
   $t->id();$t->string('name',120)->unique();$t->unsignedInteger('price_pence');$t->unsignedInteger('storage_warning_gib')->nullable();$t->boolean('active')->default(true);$t->timestamps();
  });
  Schema::table('hosting_contracts',function(Blueprint $t){
   $t->foreignId('hosting_package_id')->nullable()->constrained()->restrictOnDelete();
   $t->string('billing_interval',10)->default('monthly');$t->date('next_bill_on')->nullable();
  });
  Schema::create('hosting_invoices',function(Blueprint $t){
   $t->id();$t->foreignId('hosting_contract_id')->constrained()->restrictOnDelete();
   $t->date('period_start');$t->date('period_end');$t->unsignedInteger('amount_pence');$t->string('state',10)->default('open');
   $t->string('payment_reference',150)->nullable();$t->timestamp('paid_at')->nullable();$t->timestamps();
   $t->unique(['hosting_contract_id','period_start']);$t->index(['state','period_end']);
  });
  Schema::create('hosting_provision_requests',function(Blueprint $t){
   $t->id();$t->foreignId('hosting_allocation_id')->unique()->constrained()->restrictOnDelete();
   $t->uuid('request_key')->unique();$t->string('server_name',63)->unique();$t->string('server_type',50);$t->string('location',50);$t->unsignedBigInteger('ssh_key_id');
   $t->string('state',20);$t->string('provider_server_id',50)->nullable();$t->timestamps();
  });
 }
 public function down():void{
  Schema::dropIfExists('hosting_provision_requests');Schema::dropIfExists('hosting_invoices');
  Schema::table('hosting_contracts',function(Blueprint $t){$t->dropConstrainedForeignId('hosting_package_id');$t->dropColumn(['billing_interval','next_bill_on']);});
  Schema::dropIfExists('hosting_packages');
 }
};
