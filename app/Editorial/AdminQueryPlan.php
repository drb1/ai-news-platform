<?php
namespace App\Editorial;

use App\Models\{Article,AiUsage,EditorialEvent,MediaAsset};
use Illuminate\Support\Facades\DB;

/** Diagnostic SELECTs only. Never print SQL, bound values, filters or article content. */
final class AdminQueryPlan{
 public function run(string $search='',?int $author=null,?int $articleId=null,bool $analyze=false):array{
  if(DB::connection()->getDriverName()!=='pgsql')throw new \RuntimeException('PostgreSQL is required for this report.');
  $base=Article::newsOnly()->when($author!==null,fn($q)=>$q->where('user_id',$author));
  $list=(clone $base)->select(['id','category_id','user_id','title','author_name','source_language','image_path','status','scheduled_at','updated_at'])->latest('updated_at')->orderByDesc('id')->limit(21);
  $queries=[
   'Article list'=>$list,
   'Published filter'=>(clone $list)->where('status','published'),
   'Article counters'=>(clone $base)->selectRaw('status, COUNT(*) AS total')->groupBy('status'),
   'Media picker'=>MediaAsset::query()->select(['id','name','alt_text'])->orderByDesc('id')->limit(21),
  ];
  if($search!==''){
   $queries['Headline search']=(clone $list)->where('title','like','%'.$search.'%');
   $queries['Media name search']=(clone $queries['Media picker'])->where('name','like','%'.$search.'%');
  }
  if($articleId!==null){
   $article=Article::findOrFail($articleId);
   $jobs=AiUsage::where('article_id',$article->id)->where('source_hash',$article->sourceHash());
   $latest=(clone $jobs)->selectRaw('MAX(id)')->groupBy('kind');
   $queries['Latest AI jobs']=$jobs->whereIn('id',$latest);
   $queries['Recent editorial activity']=EditorialEvent::where('article_id',$article->id)->latest('id')->limit(20);
  }
  $reports=[];
  foreach($queries as $name=>$builder){
   $query=$builder->toBase();
   try{
    $reports[$name]=DB::transaction(function()use($query,$analyze){
     DB::statement('SET LOCAL statement_timeout = 5000');
     DB::statement('SET LOCAL lock_timeout = 1000');
     $prefix=$analyze?'EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) ':'EXPLAIN (FORMAT JSON) ';
     $row=(array)DB::selectOne($prefix.$query->toSql(),$query->getBindings());
     $document=json_decode((string)reset($row),true,128,JSON_THROW_ON_ERROR)[0];
     return self::summarize($document);
    });
   }catch(\Throwable){$reports[$name]=['error'=>'Plan unavailable or timed out'];}
  }
  return $reports;
 }
 public static function summarize(array $document):array{
  $plan=$document['Plan'];$nodes=[];$indexes=[];
  $walk=function(array $node)use(&$walk,&$nodes,&$indexes){
   if(isset($node['Node Type']))$nodes[]=$node['Node Type'];
   if(isset($node['Index Name']))$indexes[]=$node['Index Name'];
   foreach($node['Plans']??[] as $child)$walk($child);
  };$walk($plan);
  return ['nodes'=>array_values(array_unique($nodes)),'indexes'=>array_values(array_unique($indexes)),
   'estimated_rows'=>$plan['Plan Rows']??null,'estimated_cost'=>$plan['Total Cost']??null,
   'planning_ms'=>$document['Planning Time']??null,'execution_ms'=>$document['Execution Time']??null,
   'actual_rows'=>$plan['Actual Rows']??null,'shared_hits'=>$plan['Shared Hit Blocks']??null,'shared_reads'=>$plan['Shared Read Blocks']??null];
 }
}
