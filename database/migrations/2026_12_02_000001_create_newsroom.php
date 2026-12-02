<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email')->unique();$t->string('password');$t->string('role')->default('editor');$t->rememberToken();$t->timestamps();});
  Schema::create('website_members',function(Blueprint $t){$t->foreignId('website_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->string('role');$t->timestamps();$t->primary(['website_id','user_id']);});
  Schema::create('categories',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->string('slug');$t->unique(['website_id','slug']);$t->string('name_ne');$t->string('name_en');$t->timestamps();$t->unique(['website_id','id']);});
  Schema::create('articles',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->unsignedBigInteger('category_id');$t->foreign(['website_id','category_id'])->references(['website_id','id'])->on('categories')->restrictOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->string('slug');$t->unique(['website_id','slug']);$t->unsignedBigInteger('legacy_id')->nullable();$t->unique(['website_id','legacy_id']);$t->string('title');$t->longText('body');$t->string('status')->default('draft');$t->timestamp('published_at')->nullable();$t->string('image_path')->nullable();$t->string('image_credit')->nullable();$t->boolean('featured')->default(false);$t->timestamps();$t->index(['website_id','status','published_at']);$t->unique(['website_id','id']);});
  Schema::create('ai_outputs',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->unsignedBigInteger('article_id');$t->foreign(['website_id','article_id'])->references(['website_id','id'])->on('articles')->cascadeOnDelete();$t->string('kind',24);$t->char('source_hash',64);$t->json('payload');$t->timestamp('approved_at')->nullable();$t->timestamps();$t->unique(['article_id','kind','source_hash']);});
  Schema::create('ai_usages',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->unsignedBigInteger('article_id');$t->foreign(['website_id','article_id'])->references(['website_id','id'])->on('articles')->restrictOnDelete();$t->string('kind');$t->char('source_hash',64);$t->string('status');$t->unsignedInteger('input_chars');$t->string('billing_mode');$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('ai_usages');Schema::dropIfExists('ai_outputs');Schema::dropIfExists('articles');Schema::dropIfExists('categories');Schema::dropIfExists('website_members');Schema::dropIfExists('users');}
};
