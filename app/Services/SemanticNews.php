<?php
namespace App\Services;
use App\Models\{Article,AiOutput,AiUsage,Licence,PublisherAiCredential};
use App\Tenancy\CurrentSite;
use App\Billing\Entitlements;
use App\Editorial\ArticleText;
use Illuminate\Support\Facades\{Http,Cache,Log};
final class SemanticNews{
 public function key(Licence $lic):string{
  if((int)$lic->organisation_id!==(int)app(CurrentSite::class)->get()->organisation_id)throw new \RuntimeException('Invalid licence.');
  $key=$lic->ai_mode==='byok'?PublisherAiCredential::where('organisation_id',$lic->organisation_id)->first()?->openai_key:app(GlobalAi::class)->value('openai_key');
  if(!$key)throw new \RuntimeException('Configure OpenAI credentials.');return $key;
 }
 public function embed(string $text,Licence $lic,string $kind='embedding'):array{
  $payload=['model'=>'text-embedding-3-small','dimensions'=>256,'input'=>mb_substr(trim($text),0,4000)];$res=$lic->ai_mode==='gateway'?app(GlobalAi::class)->request($lic,$kind,$payload):Http::withToken($this->key($lic))->connectTimeout(4)->timeout(15)->post('https://api.openai.com/v1/embeddings',$payload)->throw()->json();
  $v=$res['data'][0]['embedding']??[];if(count($v)!==256||count(array_filter($v,fn($n)=>is_numeric($n)&&is_finite((float)$n)))!==256)throw new \RuntimeException('Invalid embedding.');return array_map('floatval',$v);
 }
 public static function cosine(array $a,array $b):float{
  if(count($a)!==256||count($b)!==256)return 0;$dot=$aa=$bb=0.0;foreach($a as $i=>$x){$y=$b[$i];$dot+=$x*$y;$aa+=$x*$x;$bb+=$y*$y;}return $aa&&$bb?$dot/sqrt($aa*$bb):0;
 }
 public function vector(Article $article):?array{
  $o=$article->outputs()->where('kind','embedding')->where('source_hash',$article->sourceHash())->first();return $o?->payload['vector']??null;
 }
 public function rank(array $vector,bool $english=false,?int $exclude=null):array{
  $indexed=app(VectorIndex::class)->rank($vector,$english,$exclude);if($indexed!==null&&$indexed!==[])return $indexed;
  $scores=[];
  $rows=AiOutput::where('kind','embedding')->whereHas('article',fn($q)=>$q->visible()->forEdition($english)->whereColumn('articles.current_source_hash','ai_outputs.source_hash')->when($exclude,fn($q)=>$q->whereKeyNot($exclude)))->latest('id')->limit(1000)->cursor();
  foreach($rows as $row){if(($row->payload['model']??null)!=='text-embedding-3-small')continue;$scores[$row->article_id]=self::cosine($vector,$row->payload['vector']??[]);}
  arsort($scores);return $scores;
 }
 public function duplicates(Article $a,Licence $lic):array{
  $v=$this->vector($a)??$this->embed($a->title."\n".ArticleText::plain($a->body,$a->body_format??'plain'),$lic,'duplicate');
  $scores=$this->rank($v,false,$a->id);foreach($this->rank($v,true,$a->id) as $id=>$score)$scores[$id]=max($scores[$id]??-1,$score);arsort($scores);$scores=array_slice($scores,0,5,true);$matches=[];$articles=Article::visible()->whereIn('id',array_keys($scores))->get()->keyBy('id');
  foreach($scores as $id=>$score){if($score<.72||!$articles->has($id))continue;$other=$articles->get($id);$matches[]=['headline'=>$other->title,'slug'=>$other->slug,'similarity'=>round($score,3)];}
  return ['matches'=>$matches,'note'=>'Similarity is not proof of duplication. Only indexed published stories are compared.'];
 }
 public function search(string $q,bool $english):array{
  if(!config('lnn.semantic_enabled')||app()->environment('testing'))return [];
  try{
   $lic=app(Entitlements::class)->requireAi('embedding');if($lic->ai_mode==='prepaid')return [];
   $site=app(CurrentSite::class)->id();$cache='semantic-query:'.$site.':'.hash('sha256',mb_strtolower($q));$v=Cache::get($cache);
   if(!$v){$lock=Cache::lock('semantic-budget:'.$site,20);if(!$lock->get())return [];try{$v=Cache::get($cache);if(!$v){$budget='semantic-count:'.$site.':'.now()->toDateString();$n=(int)Cache::get($budget,0);if($n>=max(0,(int)config('lnn.semantic_daily_limit',100)))return [];Cache::put($budget,$n+1,now()->addDay());$v=$this->embed($q,$lic);Cache::put($cache,$v,now()->addHour());}}finally{$lock->release();}}
   return array_keys(array_filter($this->rank($v,$english),fn($score)=>$score>=.42));
  }catch(\Throwable){return [];}
 }
 public function index(int $limit):int{
  $lic=app(Entitlements::class)->requireAi('embedding');if($lic->ai_mode==='prepaid')return 0;$count=0;
  $articles=Article::visible()->where('is_demo',false)->whereDoesntHave('outputs',fn($q)=>$q->where('kind','embedding')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))->latest('published_at')->limit($limit)->get();
  foreach($articles as $a){$hash=$a->sourceHash();$lock=Cache::lock('lnn-ai:'.app(CurrentSite::class)->id().':'.$a->id.':embedding',120);if(!$lock->get())continue;$usage=null;try{if($this->vector($a))continue;$usage=AiUsage::create(['article_id'=>$a->id,'kind'=>'embedding','source_hash'=>$hash,'status'=>'started','input_chars'=>mb_strlen($a->title.$a->body),'billing_mode'=>$lic->ai_mode]);$v=$this->embed($a->title."\n".ArticleText::plain($a->body,$a->body_format??'plain'),$lic);if(Article::whereKey($a->id)->value('current_source_hash')!==$hash)throw new \RuntimeException('Article changed.');$a->outputs()->firstOrCreate(['kind'=>'embedding','source_hash'=>$hash],['payload'=>['model'=>'text-embedding-3-small','vector'=>$v]]);$usage->update(['status'=>'generated']);try{app(VectorIndex::class)->put($a,$v);}catch(\Throwable $e){Log::warning('Vector index sync failed',['article_id'=>$a->id]);}$count++;}catch(\Throwable $e){$usage?->update(['status'=>'failed']);Log::warning('Semantic indexing failed',['article_id'=>$a->id]);break;}finally{$lock->release();}}
  return $count;
 }
}