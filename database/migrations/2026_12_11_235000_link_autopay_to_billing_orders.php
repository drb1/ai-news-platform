<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{Schema::table('billing_orders',fn(Blueprint $t)=>$t->foreignId('hosting_autopay_mandate_id')->nullable()->constrained('hosting_autopay_mandates')->restrictOnDelete());}
 public function down():void{Schema::table('billing_orders',fn(Blueprint $t)=>$t->dropConstrainedForeignId('hosting_autopay_mandate_id'));}
};
