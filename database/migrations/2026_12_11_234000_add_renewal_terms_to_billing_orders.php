<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{Schema::table('billing_orders',fn(Blueprint $t)=>$t->json('renewal_terms')->nullable());}
 public function down():void{Schema::table('billing_orders',fn(Blueprint $t)=>$t->dropColumn('renewal_terms'));}
};
