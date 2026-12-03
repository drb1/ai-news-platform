<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::create('reader_accounts',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->string('provider',20);$t->string('provider_subject',191);$t->string('name',150);$t->rememberToken();$t->timestamps();$t->unique(['website_id','provider','provider_subject'],'reader_provider_identity');});}
 public function down():void{Schema::dropIfExists('reader_accounts');}
};