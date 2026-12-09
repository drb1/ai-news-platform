<?php
namespace App\Editorial;
use App\Models\Article;
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
final class PublicFeed{
 public static function key(int $site):string{return 'public-feed:revision:'.$site;}
 public static function invalidate(int $site):void{try{Cache::put(self::key($site),bin2hex(random_bytes(12)),now()->addDays(2));}catch(\Throwable){/* TTL and live visibility checks remain the safety boundary. */}}
 public function rows(Builder|\Illuminate\Database\Eloquent\Relations\Relation $query,string $feed,int $limit,bool $english,?callable $candidateIds=null):\Illuminate\Database\Eloquent\Collection{
  if($query instanceof \Illuminate\Database\Eloquent\Relations\Relation)$query=$query->getQuery();
  $limit=max(1,min(60,$limit));$site=app(CurrentSite::class)->id();
  $ttl=max(0,min(60,(int)config('lnn.public_feed_ttl',20)));
  $select=$candidateIds??fn()=>(clone $query)->reorder()->setEagerLoads([])->orderByRaw($this->ordering($feed))->limit($limit)->pluck('articles.id')->all();
  if(!$ttl||DemoNews::allowed()||app(Design::class)->preview()){
   if(!$candidateIds)return $query->limit($limit)->get();
   $ids=$select();
  }else{
   try{$key='public-feed:v1:'.$site.':'.($english?'en':'ne').':'.Cache::get(self::key($site),'initial').':'.hash('sha256',$feed.':'.$limit);
   $ids=app(FeedCandidateCache::class)->remember($key,$ttl,$select);}catch(\Throwable){return $query->limit($limit)->get();}
  }
  // Recheck visibility, scope, edition, and category on every hit. Never cache HTML or reader state.
  if(!$ids)return new \Illuminate\Database\Eloquent\Collection;
  $rows=(clone $query)->whereIn('articles.id',$ids)->get()->keyBy('id');
  return new \Illuminate\Database\Eloquent\Collection(array_values(array_filter(array_map(fn($id)=>$rows->get($id),$ids))));
 }
 private function ordering(string $feed):string{return match($feed){'home'=>'featured DESC, published_at DESC, id DESC','popular'=>'views DESC, published_at DESC, id DESC',default=>'published_at DESC, id DESC'};}
}
