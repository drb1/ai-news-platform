<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('category_archive_runs',function(Blueprint $t){
   $t->uuid('id')->primary();$t->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
   $t->string('status',24);$t->json('policy');$t->unsignedBigInteger('cursor')->default(0);
   $t->unsignedBigInteger('reserved_microusd')->default(0);$t->unsignedBigInteger('processed')->default(0);
   $t->unsignedBigInteger('pending_reserve_microusd')->default(0);$t->uuid('pending_group')->nullable();$t->timestamps();$t->index(['website_id','status']);
  });
 }
 public function down():void{Schema::dropIfExists('category_archive_runs');}
};
