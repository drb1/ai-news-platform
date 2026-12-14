<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration{
 public function up():void{Schema::table('cms_entries',fn(Blueprint $t)=>$t->string('locale',35)->change());}
 public function down():void{
  if(DB::table('cms_entries')->whereRaw('length(locale) > 2')->exists())throw new \RuntimeException('Cannot shrink locale column without losing language identities.');
  Schema::table('cms_entries',fn(Blueprint $t)=>$t->string('locale',2)->change());
 }
};
