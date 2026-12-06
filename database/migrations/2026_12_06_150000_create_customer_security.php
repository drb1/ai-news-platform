<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('customer_accounts',function(Blueprint $t){$t->boolean('verification_required')->default(false);$t->timestamp('email_verified_at')->nullable();$t->text('totp_secret')->nullable();$t->unsignedBigInteger('totp_step')->nullable();});
  Schema::create('customer_security_tokens',function(Blueprint $t){$t->id();$t->foreignId('customer_account_id')->constrained()->cascadeOnDelete();$t->string('purpose',12);$t->char('digest',64)->unique();$t->timestamp('expires_at');$t->unique(['customer_account_id','purpose']);});
 }
 public function down():void{Schema::dropIfExists('customer_security_tokens');Schema::table('customer_accounts',fn(Blueprint $t)=>$t->dropColumn(['verification_required','email_verified_at','totp_secret','totp_step']));}
};
