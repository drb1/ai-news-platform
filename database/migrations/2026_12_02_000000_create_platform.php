<?php
use Illuminate\Database\Migrations\Migration;use Illuminate\Database\Schema\Blueprint;use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('organisations',function(Blueprint $t){$t->id();$t->string('slug')->unique();$t->string('name');$t->timestamps();});
  Schema::create('websites',function(Blueprint $t){$t->id();$t->foreignId('organisation_id')->constrained()->restrictOnDelete();$t->string('domain')->unique();$t->string('name');$t->string('tagline')->nullable();$t->boolean('active')->default(true);$t->timestamps();});
  Schema::create('plans',function(Blueprint $t){$t->id();$t->string('code')->unique();$t->string('name');$t->json('features');$t->unsignedInteger('website_limit')->default(1);$t->unsignedInteger('editor_limit')->default(2);$t->boolean('active')->default(true);$t->timestamps();});
  Schema::create('licences',function(Blueprint $t){$t->id();$t->foreignId('organisation_id')->unique()->constrained()->restrictOnDelete();$t->foreignId('plan_id')->constrained()->restrictOnDelete();$t->string('kind');$t->string('status')->default('active');$t->timestamp('starts_at');$t->timestamp('ends_at')->nullable();$t->timestamp('updates_until')->nullable();$t->timestamp('hosting_until')->nullable();$t->string('ai_mode')->default('disabled');$t->timestamps();});
 }
 public function down():void {Schema::dropIfExists('licences');Schema::dropIfExists('plans');Schema::dropIfExists('websites');Schema::dropIfExists('organisations');}
};
