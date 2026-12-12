<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('commercial_orders',fn(Blueprint $t)=>$t->json('onboarding_details')->nullable());
  Schema::table('billing_orders',function(Blueprint $t){$t->foreignId('commercial_order_id')->nullable()->constrained('commercial_orders')->restrictOnDelete();$t->index(['commercial_order_id','status']);});
 }
 public function down():void{
  Schema::table('billing_orders',function(Blueprint $t){$t->dropIndex(['commercial_order_id','status']);$t->dropConstrainedForeignId('commercial_order_id');});
  Schema::table('commercial_orders',fn(Blueprint $t)=>$t->dropColumn('onboarding_details'));
 }
};
