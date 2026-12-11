<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('ai_outputs',function(Blueprint $t){
  $t->boolean('auto_approval_pending')->default(false);
  $t->index(['website_id','auto_approval_pending','article_id'],'ai_outputs_auto_approval_idx');
 });}
 public function down():void{Schema::table('ai_outputs',function(Blueprint $t){
  $t->dropIndex('ai_outputs_auto_approval_idx');
  $t->dropColumn('auto_approval_pending');
 });}
};
