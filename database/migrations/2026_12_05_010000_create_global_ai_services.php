<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('global_ai_settings',function(Blueprint $t){$t->id();$t->text('settings');$t->timestamps();});
  Schema::create('publisher_ai_policies',function(Blueprint $t){$t->id();$t->foreignId('organisation_id')->unique()->constrained()->restrictOnDelete();$t->unsignedInteger('daily_units')->default(0);$t->unsignedInteger('monthly_units')->default(0);$t->timestamps();});
  Schema::create('global_ai_requests',function(Blueprint $t){$t->id();$t->foreignId('organisation_id')->constrained()->restrictOnDelete();$t->uuid('request_id');$t->string('kind',24);$t->unsignedInteger('units');$t->string('status',20);$t->unsignedInteger('input_tokens')->nullable();$t->unsignedInteger('output_tokens')->nullable();$t->timestamps();$t->unique(['organisation_id','request_id']);$t->index(['organisation_id','created_at']);});
 }
 public function down():void{Schema::dropIfExists('global_ai_requests');Schema::dropIfExists('publisher_ai_policies');Schema::dropIfExists('global_ai_settings');}
};
