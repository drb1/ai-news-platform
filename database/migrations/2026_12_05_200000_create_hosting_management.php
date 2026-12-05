<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
 public function up():void{
  Schema::create('hosting_pools',function(Blueprint $t){
   $t->id();$t->string('name',120)->unique();$t->string('provider',100);
   $t->unsignedInteger('cpu');$t->unsignedInteger('ram_mib');$t->unsignedInteger('disk_gib');$t->unsignedInteger('ipv4');
   $t->unsignedInteger('monthly_cost_pence');$t->timestamps();
  });
  Schema::create('hosting_allocations',function(Blueprint $t){
   $t->id();$t->foreignId('hosting_pool_id')->constrained()->restrictOnDelete();
   $t->foreignId('remote_server_id')->nullable()->unique()->constrained()->restrictOnDelete();
   $t->string('label',120);$t->string('kind',20);$t->string('state',20)->default('reserved');
   $t->unsignedInteger('cpu');$t->unsignedInteger('ram_mib');$t->unsignedInteger('disk_gib');$t->unsignedInteger('ipv4');
   $t->string('provider_reference',150)->nullable();$t->unsignedInteger('monthly_price_pence')->default(0);
   $t->timestamps();$t->index(['hosting_pool_id','state']);
  });
  // Central commercial records are not part of the editorial tenant snapshot.
  Schema::create('hosting_contracts',function(Blueprint $t){
   $t->id();$t->foreignId('publisher_site_id')->unique()->constrained('websites')->restrictOnDelete();
   $t->unsignedInteger('monthly_price_pence');$t->unsignedInteger('storage_warning_gib')->nullable();
   $t->date('paid_through')->nullable();$t->timestamps();
  });
 }
 public function down():void{
  Schema::dropIfExists('hosting_contracts');Schema::dropIfExists('hosting_allocations');Schema::dropIfExists('hosting_pools');
 }
};
