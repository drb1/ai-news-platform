<?php
namespace App\Services;
use App\Models\Article;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Log};
final class VectorIndex{
 public function enabled():bool{return config('lnn.vector_backend')==='pgvector'&&DB::connection()->getDriverName()==='pgsql';}
 private function literal(array $v):string{
  if(count($v)!==256||count(array_filter($v,fn($n)=>is_numeric($n)&&is_finite((float)$n)))!==256)throw new \InvalidArgumentException('Invalid vector.');
  return json_encode(array_map('floatval',$v),JSON_THROW_ON_ERROR);
 }
 public function setup():void{
  if(DB::connection()->getDriverName()!=='pgsql')throw new \RuntimeException('PostgreSQL with pgvector is required.');
  DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
  DB::statement('CREATE TABLE IF NOT EXISTS news_vectors (website_id bigint NOT NULL REFERENCES websites(id) ON DELETE CASCADE, article_id bigint NOT NULL REFERENCES articles(id) ON DELETE CASCADE, source_hash char(64) NOT NULL, embedding vector(256) NOT NULL, PRIMARY KEY (website_id,article_id))');
  DB::statement('CREATE INDEX IF NOT EXISTS news_vectors_hnsw ON news_vectors USING hnsw (embedding vector_cosine_ops)');
 }
 public function put(Article $article,array $vector):void{
  if(!$this->enabled())return;
  DB::statement('INSERT INTO news_vectors (website_id,article_id,source_hash,embedding) VALUES (?,?,?,CAST(? AS vector)) ON CONFLICT (website_id,article_id) DO UPDATE SET source_hash=EXCLUDED.source_hash,embedding=EXCLUDED.embedding',[app(CurrentSite::class)->id(),$article->id,$article->sourceHash(),$this->literal($vector)]);
 }
 public function rank(array $vector,bool $english,?int $exclude):?array{
  if(!$this->enabled())return null;
  try{
   $site=app(CurrentSite::class)->id();$v=$this->literal($vector);
   $q=DB::table('news_vectors as v')->join('articles as a',function($j){$j->on('v.article_id','=','a.id')->on('v.website_id','=','a.website_id')->on('v.source_hash','=','a.current_source_hash');})->where('v.website_id',$site)->where('a.status','published')->where('a.published_at','<=',now())->when(!\App\Editorial\DemoNews::allowed(),fn($q)=>$q->where('a.is_demo',false))->when($exclude,fn($q)=>$q->where('a.id','<>',$exclude))->where(fn($q)=>$q->where('a.source_language',$english?'en':'ne')->orWhereExists(fn($b)=>$b->selectRaw('1')->from('ai_outputs as o')->whereColumn('o.article_id','a.id')->whereColumn('o.website_id','a.website_id')->whereColumn('o.source_hash','a.current_source_hash')->where('o.kind','translation')->whereNotNull('o.approved_at'))->orWhereNotNull('a.retained_translation'));
   $rows=$q->select('a.id')->selectRaw('1 - (v.embedding <=> CAST(? AS vector)) AS score',[$v])->orderByRaw('v.embedding <=> CAST(? AS vector)',[$v])->limit(100)->get();
   return $rows->mapWithKeys(fn($r)=>[(int)$r->id=>(float)$r->score])->all();
  }catch(\Throwable $e){Log::warning('Vector query fallback',['website_id'=>app(CurrentSite::class)->id(),'exception'=>get_class($e)]);return null;}
 }
 public function sync():int{
  $n=0;
  foreach(Article::visible()->whereHas('outputs',fn($q)=>$q->where('kind','embedding')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))->lazyById(100) as $a){$v=app(SemanticNews::class)->vector($a);if($v){$this->put($a,$v);$n++;}}
  return $n;
 }
}