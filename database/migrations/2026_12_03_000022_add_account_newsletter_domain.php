<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration{
 public function up():void{
  Schema::create('password_reset_tokens',function(Blueprint $t){$t->string('email')->primary();$t->string('token');$t->timestamp('created_at')->nullable();});
  Schema::table('websites',function(Blueprint $t){$t->string('domain_token',64)->nullable();$t->timestamp('domain_verified_at')->nullable();$t->boolean('search_indexing')->default(true);$t->boolean('newsletter_enabled')->default(false);});
  DB::table('websites')->whereNull('domain_token')->orderBy('id')->chunkById(100,function($sites){foreach($sites as $s)DB::table('websites')->where('id',$s->id)->update(['domain_token'=>bin2hex(random_bytes(24))]);});
  Schema::create('newsletter_subscribers',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->string('email',254);$t->string('language',2)->default('ne');$t->string('confirm_hash',64)->nullable();$t->timestamp('confirm_until')->nullable();$t->string('unsubscribe_hash',64)->nullable();$t->timestamp('confirmed_at')->nullable();$t->timestamp('unsubscribed_at')->nullable();$t->timestamps();$t->unique(['website_id','email']);$t->index(['website_id','confirmed_at']);});
 }
 public function down():void{Schema::dropIfExists('newsletter_subscribers');Schema::table('websites',fn(Blueprint $t)=>$t->dropColumn(['domain_token','domain_verified_at','search_indexing','newsletter_enabled']));Schema::dropIfExists('password_reset_tokens');}
};