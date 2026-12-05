<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::create('publisher_enquiries',function(Blueprint $t){$t->id();$t->string('publisher',150);$t->string('contact',150);$t->string('email',254);$t->string('domain',253)->nullable();$t->string('hosting',20);$t->string('licence',20);$t->text('message')->nullable();$t->string('status',20)->default('new');$t->foreignId('organisation_id')->nullable()->constrained()->restrictOnDelete();$t->timestamps();$t->index(['status','created_at']);});}
 public function down():void{Schema::dropIfExists('publisher_enquiries');}
};
