<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration{
 public function up():void{
 Schema::create('article_revisions',function(Blueprint $t){$t->id();$t->foreignId('website_id')->constrained()->restrictOnDelete();$t->foreignId('article_id')->constrained()->cascadeOnDelete();$t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();$t->unsignedInteger('revision');$t->json('snapshot');$t->timestamps();$t->unique(['article_id','revision']);});
 $keys=\App\Models\ArticleRevision::FIELDS;
 DB::table('articles')->orderBy('id')->chunkById(100,function($rows)use($keys){foreach($rows as $a){$data=array_intersect_key((array)$a,array_flip($keys));$data['inline_media']=json_decode($data['inline_media']??'[]',true);DB::table('article_revisions')->insert(['website_id'=>$a->website_id,'article_id'=>$a->id,'revision'=>$a->revision,'snapshot'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);}});
 }
 public function down():void{Schema::dropIfExists('article_revisions');}
};