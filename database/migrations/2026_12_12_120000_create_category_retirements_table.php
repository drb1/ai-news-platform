<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
 public function up(): void {
  Schema::create('category_retirements',function(Blueprint $table){
   $table->id();
   $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
   $table->unsignedBigInteger('category_id');
   $table->string('slug',191);
   $table->string('name_ne',255);
   $table->string('name_en',255);
   $table->string('redirect_slug',191)->nullable();
   $table->unsignedBigInteger('retired_by');
   $table->timestamp('retired_at');
   $table->unique(['website_id','category_id']);
   $table->unique(['website_id','slug']);
  });
 }
 public function down(): void {
  if (\Illuminate\Support\Facades\DB::table('category_retirements')->exists()) {
   throw new \RuntimeException('Restore retired categories before dropping retirement history.');
  }
  Schema::dropIfExists('category_retirements');
 }
};
