<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('commercial_agreements',function(Blueprint $t){$t->id();$t->string('version',50)->unique();$t->text('body');$t->unsignedInteger('sla_basis_points')->nullable();$t->timestamp('published_at')->nullable();$t->timestamps();});
  Schema::create('commercial_agreement_acceptances',function(Blueprint $t){$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->foreignId('commercial_agreement_id')->constrained()->restrictOnDelete();$t->timestamp('accepted_at');$t->primary(['customer_account_id','commercial_agreement_id'],'commercial_acceptance_pk');});
  Schema::create('commercial_promotions',function(Blueprint $t){$t->id();$t->string('code',40)->unique();$t->unsignedSmallInteger('percent');$t->string('kind',20)->nullable();$t->unsignedInteger('max_uses');$t->timestamp('starts_at');$t->timestamp('ends_at');$t->boolean('active')->default(true);$t->timestamps();});
  Schema::create('commercial_promotion_uses',function(Blueprint $t){$t->foreignId('commercial_promotion_id')->constrained()->restrictOnDelete();$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->foreignId('commercial_order_id')->unique()->constrained()->restrictOnDelete();$t->timestamp('created_at');$t->primary(['commercial_promotion_id','customer_account_id'],'commercial_promotion_customer_pk');});
  Schema::table('commercial_orders',function(Blueprint $t){$t->foreignId('commercial_agreement_id')->nullable()->constrained()->restrictOnDelete();$t->foreignId('commercial_promotion_id')->nullable()->constrained()->restrictOnDelete();$t->string('promotion_code',40)->nullable();$t->unsignedSmallInteger('promotion_percent')->nullable();});
  Schema::table('commercial_order_items',fn(Blueprint $t)=>$t->unsignedBigInteger('discount_pence')->default(0));
  Schema::create('commercial_sla_incidents',function(Blueprint $t){$t->id();$t->foreignId('customer_account_id')->constrained()->restrictOnDelete();$t->string('service',150);$t->timestamp('started_at');$t->timestamp('ended_at')->nullable();$t->text('description');$t->boolean('excluded')->default(false);$t->timestamps();$t->index(['customer_account_id','started_at']);});
 }
 public function down():void{Schema::dropIfExists('commercial_sla_incidents');Schema::table('commercial_order_items',fn(Blueprint $t)=>$t->dropColumn('discount_pence'));Schema::table('commercial_orders',function(Blueprint $t){$t->dropConstrainedForeignId('commercial_agreement_id');$t->dropConstrainedForeignId('commercial_promotion_id');$t->dropColumn(['promotion_code','promotion_percent']);});Schema::dropIfExists('commercial_promotion_uses');Schema::dropIfExists('commercial_promotions');Schema::dropIfExists('commercial_agreement_acceptances');Schema::dropIfExists('commercial_agreements');}
};
