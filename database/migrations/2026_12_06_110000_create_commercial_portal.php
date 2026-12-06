<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('customer_accounts',function(Blueprint $t){$t->id();$t->string('name',150);$t->string('email',254)->unique();$t->string('password');$t->boolean('active')->default(true);$t->string('setup_hash',64)->nullable()->unique();$t->timestamp('setup_until')->nullable();$t->unsignedBigInteger('session_version')->default(0);$t->timestamps();});
  Schema::create('customer_organisations',function(Blueprint $t){$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->foreignId('organisation_id')->unique()->constrained()->restrictOnDelete();$t->primary(['customer_account_id','organisation_id']);});
  Schema::create('customer_allocations',function(Blueprint $t){$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->foreignId('hosting_allocation_id')->unique()->constrained()->restrictOnDelete();$t->primary(['customer_account_id','hosting_allocation_id']);});
  Schema::create('commercial_products',function(Blueprint $t){$t->id();$t->string('name',120)->unique();$t->string('kind',20);$t->text('description');$t->unsignedInteger('amount_pence');$t->string('interval',12);$t->boolean('active')->default(true);$t->timestamps();});
  Schema::create('commercial_orders',function(Blueprint $t){$t->id();$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->uuid('reference')->unique();$t->string('status',20)->default('requested');$t->text('customer_note')->nullable();$t->text('operator_note')->nullable();$t->timestamps();$t->index(['customer_account_id','id']);});
  Schema::create('commercial_order_items',function(Blueprint $t){$t->id();$t->foreignId('commercial_order_id')->constrained()->restrictOnDelete();$t->foreignId('commercial_product_id')->constrained()->restrictOnDelete();$t->string('name',120);$t->string('kind',20);$t->string('interval',12);$t->unsignedInteger('unit_pence');$t->unsignedTinyInteger('quantity');$t->timestamps();});
  Schema::create('customer_tickets',function(Blueprint $t){$t->id();$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->string('subject',150);$t->string('kind',20)->default('support');$t->foreignId('hosting_allocation_id')->nullable()->constrained()->restrictOnDelete();$t->string('status',20)->default('open');$t->timestamps();$t->index(['customer_account_id','status','id']);});
  Schema::create('customer_ticket_messages',function(Blueprint $t){$t->id();$t->foreignId('customer_ticket_id')->constrained()->restrictOnDelete();$t->string('author',12);$t->text('body');$t->timestamps();});
 }
 public function down():void{foreach(['customer_ticket_messages','customer_tickets','commercial_order_items','commercial_orders','commercial_products','customer_allocations','customer_organisations','customer_accounts'] as $table)Schema::dropIfExists($table);}
};
