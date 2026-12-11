<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('billing_orders',function(Blueprint $t){
   $t->date('service_period_start')->nullable();
   $t->date('service_period_end')->nullable();
   $t->index(['commercial_order_id','purpose','service_period_start'],'billing_package_renewal_lookup');
  });
 }
 public function down():void{
  Schema::table('billing_orders',function(Blueprint $t){$t->dropIndex('billing_package_renewal_lookup');$t->dropColumn(['service_period_start','service_period_end']);});
 }
};
