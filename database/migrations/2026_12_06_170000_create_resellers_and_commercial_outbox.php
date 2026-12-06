<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('commercial_resellers',function(Blueprint $t){$t->id();$t->foreignId('owner_customer_id')->unique()->constrained('customer_accounts')->restrictOnDelete();$t->string('brand',100);$t->string('accent',7)->default('#de1c3e');$t->string('support_email',254);$t->boolean('active')->default(true);$t->timestamps();});
  Schema::table('customer_accounts',fn(Blueprint $t)=>$t->foreignId('commercial_reseller_id')->nullable()->constrained()->restrictOnDelete());
  Schema::create('commercial_notifications',function(Blueprint $t){$t->id();$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->string('event_key',150)->unique();$t->string('subject',150);$t->text('body');$t->string('state',15)->default('pending');$t->unsignedSmallInteger('attempts')->default(0);$t->timestamp('next_attempt_at');$t->timestamp('sent_at')->nullable();$t->timestamps();$t->index(['state','next_attempt_at','id']);$t->index(['customer_account_id','id']);});
  Schema::table('hosting_invoices',function(Blueprint $t){$t->index(['state','paid_at'],'hosting_shared_cash_idx');$t->index(['state','period_start'],'hosting_shared_due_idx');});
  Schema::table('hosting_vps_invoices',function(Blueprint $t){$t->index(['state','paid_at'],'hosting_vps_cash_idx');$t->index(['state','period_start'],'hosting_vps_due_idx');});
  Schema::table('hosting_autopay_mandates',fn(Blueprint $t)=>$t->index(['state','test_mode','id'],'hosting_autopay_scan_idx'));
  Schema::table('hosting_contracts',fn(Blueprint $t)=>$t->index(['next_bill_on','id'],'hosting_contract_due_idx'));
  Schema::table('hosting_allocations',fn(Blueprint $t)=>$t->index(['kind','state','next_bill_on','id'],'hosting_vps_due_scan_idx'));
  Schema::table('commercial_products',fn(Blueprint $t)=>$t->index(['active','kind','name'],'commercial_catalogue_idx'));
 }
 public function down():void{
  Schema::table('commercial_products',fn(Blueprint $t)=>$t->dropIndex('commercial_catalogue_idx'));Schema::table('hosting_allocations',fn(Blueprint $t)=>$t->dropIndex('hosting_vps_due_scan_idx'));Schema::table('hosting_contracts',fn(Blueprint $t)=>$t->dropIndex('hosting_contract_due_idx'));Schema::table('hosting_autopay_mandates',fn(Blueprint $t)=>$t->dropIndex('hosting_autopay_scan_idx'));
  Schema::table('hosting_vps_invoices',function(Blueprint $t){$t->dropIndex('hosting_vps_cash_idx');$t->dropIndex('hosting_vps_due_idx');});Schema::table('hosting_invoices',function(Blueprint $t){$t->dropIndex('hosting_shared_cash_idx');$t->dropIndex('hosting_shared_due_idx');});
  Schema::dropIfExists('commercial_notifications');Schema::table('customer_accounts',fn(Blueprint $t)=>$t->dropConstrainedForeignId('commercial_reseller_id'));Schema::dropIfExists('commercial_resellers');
 }
};
