<?php
namespace App\Editorial;

use App\Models\Article;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Keep video selection live and scoped; hydrate only the chosen articles. */
final class HomepageVideoSelection{
 public static function valid($id):bool{
  return is_string($id)&&preg_match('/^[A-Za-z0-9_-]{11}$/D',$id)===1;
 }

 public function heroQuery():Builder{
  $q=Article::visible()->whereNotNull('youtube_id')->latest('published_at')->orderByDesc('id');
  // PostgreSQL's C collation keeps the ASCII ranges identical to PHP's regex.
  // Other engines retain the PHP validation on lightweight candidate rows.
  if($q->getModel()->getConnection()->getDriverName()==='pgsql'){
   $q->whereRaw('articles.youtube_id COLLATE "C" ~ ?', ['^[A-Za-z0-9_-]{11}$']);
  }
  return $q;
 }

 public function hero(bool $hydrate):?Article{
  $q=$this->heroQuery();
  if($q->getModel()->getConnection()->getDriverName()==='pgsql'){
   $article=$q->first();
  }else{
   $article=$this->choose($q,1,null,100)->first();
  }
  if(!$article||!self::valid($article->youtube_id))return null;
  return $hydrate?$article->load(['category','user','outputs']):$article;
 }

 public function candidates(Builder $q):Builder{
  return (clone $q)->setEagerLoads([])->select('articles.id','articles.youtube_id');
 }

 /** Pin first, then newest distinct valid YouTube IDs, in the original order.
  * No arbitrary archive cutoff; only the current candidate chunk is in memory.
  */
 public function choose(Builder $q,int $limit,?int $pinnedId=null,int $chunk=50):Collection{
  $narrow=$this->candidates($q);
  $ids=[];$seen=[];
  $accept=static function($row)use(&$ids,&$seen){
   if(!$row||!self::valid($row->youtube_id)||isset($seen[$row->youtube_id]))return;
   $ids[]=$row->id;
   $seen[$row->youtube_id]=true;
  };
  if($pinnedId)$accept((clone $narrow)->whereKey($pinnedId)->toBase()->first());
  if(count($ids)<$limit){
   foreach($narrow->toBase()->lazy($chunk) as $row){
    $accept($row);
    if(count($ids)>=$limit)break;
   }
  }
  if(!$ids)return new Collection;
  // Reuse the complete original visibility, category and edition predicates.
  // Recheck ID validity and uniqueness in case the source changed mid-request.
  $rows=(clone $q)->whereKey($ids)->get()->keyBy('id');
  $selected=new Collection;$seen=[];
  foreach($ids as $id){
   $article=$rows->get($id);
   if(!$article||!self::valid($article->youtube_id)||isset($seen[$article->youtube_id]))continue;
   $selected->push($article);
   $seen[$article->youtube_id]=true;
  }
  return $selected;
 }
}
