<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('wordpress_transfers',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();
   $t->char('token_hash',64);$t->unsignedInteger('session_version');$t->timestamp('expires_at');$t->string('status',32)->default('created');
   $t->string('language',2);$t->string('source_url',500)->nullable();$t->unsignedBigInteger('through')->default(0);$t->unsignedInteger('total')->default(0);
   $t->unsignedBigInteger('audit_cursor')->default(0);$t->unsignedBigInteger('import_cursor')->default(0);
   $t->unsignedInteger('audited')->default(0);$t->unsignedInteger('processed')->default(0);$t->unsignedBigInteger('media_bytes')->default(0);
   $t->unsignedInteger('ready')->default(0);$t->unsignedInteger('held')->default(0);$t->unsignedInteger('quarantined')->default(0);$t->unsignedInteger('existing')->default(0);
   $t->timestamps();$t->index(['website_id','status']);
  });
  Schema::create('wordpress_transfer_items',function(Blueprint $t){
   $t->id();$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->foreignId('wordpress_transfer_id')->constrained()->cascadeOnDelete();
   $t->unsignedBigInteger('legacy_id');$t->char('digest',64);$t->string('state',24);$t->json('report');$t->unsignedBigInteger('job_id')->nullable();$t->unsignedBigInteger('article_id')->nullable();$t->unsignedInteger('article_revision')->nullable();$t->timestamp('released_at')->nullable();$t->timestamps();
   $t->unique(['wordpress_transfer_id','legacy_id']);$t->index(['website_id','wordpress_transfer_id','state']);
  });
 }
 public function down():void{Schema::dropIfExists('wordpress_transfer_items');Schema::dropIfExists('wordpress_transfers');}
};
