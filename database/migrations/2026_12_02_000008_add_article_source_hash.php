<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
 public function up():void{
  Schema::table('articles',fn(Blueprint $t)=>$t->char('current_source_hash',64)->nullable());
  DB::table('articles')->select('id','title','body','body_format')->chunkById(200,function($rows){
   foreach($rows as $row){$data=in_array($row->body_format,['markdown','html'],true)?[$row->title,$row->body,$row->body_format]:[$row->title,$row->body];
    DB::table('articles')->where('id',$row->id)->update(['current_source_hash'=>hash('sha256',json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))]);}
  });
 }
 public function down():void{Schema::table('articles',fn(Blueprint $t)=>$t->dropColumn('current_source_hash'));}
};