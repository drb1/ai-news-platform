<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('websites',fn(Blueprint $t)=>$t->string('website_type',24)->default('news'));
  Schema::create('cms_entries',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();
   $t->string('type',32);$t->string('locale',2);$t->string('slug',120);
   $t->json('draft');$t->json('published')->nullable();$t->unsignedInteger('revision')->default(1);
   $t->timestamp('published_at')->nullable();$t->timestamps();
   $t->unique(['website_id','locale','type','slug']);$t->index(['website_id','locale','type','published_at']);
  });
  Schema::create('cms_enquiries',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();
   $t->string('name',150);$t->string('email',254);$t->text('message');$t->string('status',20)->default('new');$t->timestamps();
   $t->index(['website_id','status','id']);
  });
 }
 public function down():void{
  Schema::dropIfExists('cms_enquiries');Schema::dropIfExists('cms_entries');
  Schema::table('websites',fn(Blueprint $t)=>$t->dropColumn('website_type'));
 }
};
