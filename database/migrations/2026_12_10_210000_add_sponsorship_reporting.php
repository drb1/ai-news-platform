<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration{
 public function up():void{
  Schema::create('advertisement_daily_metrics',function(Blueprint $table){
   $table->foreignId('website_id')->constrained()->cascadeOnDelete();
   $table->foreignId('advertisement_id')->constrained()->cascadeOnDelete();
   $table->date('day');
   $table->unsignedBigInteger('impressions')->default(0);
   $table->unsignedBigInteger('clicks')->default(0);
   $table->primary(['website_id','advertisement_id','day'],'ad_daily_metrics_pk');
   $table->index(['website_id','day'],'ad_daily_metrics_site_day');
  });
  Schema::table('articles',function(Blueprint $table){
   $table->string('sponsor_name',200)->nullable();
   $table->string('sponsor_url',2048)->nullable();
  });
  Schema::table('advertisements',function(Blueprint $table){
   $table->string('report_share_hash',64)->nullable();
  });
 }
 public function down():void{
  Schema::table('advertisements',fn(Blueprint $table)=>$table->dropColumn('report_share_hash'));
  Schema::table('articles',fn(Blueprint $table)=>$table->dropColumn(['sponsor_name','sponsor_url']));
  Schema::dropIfExists('advertisement_daily_metrics');
 }
};
