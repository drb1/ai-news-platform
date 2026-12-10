<?php
namespace App\Editorial;

use App\Models\{Article,Category};
use App\Tenancy\CurrentSite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/** Counts only, never article records or authorization decisions. */
final class NewsroomCounters{
 private const STATUSES=['draft','review','scheduled','published','archived'];
 private const TTL=30;
 private static function revisionKey(int $site):string{return 'newsroom:counts:v1:revision:'.$site;}
 public static function invalidate(int $site):void{
  if($site<1)return;
  try{Cache::put(self::revisionKey($site),bin2hex(random_bytes(16)),86400);}catch(\Throwable){/* Count entries expire independently after 30 seconds. */}
 }
 /** Equivalent to newsOnly() under the tenant category foreign key, without a correlated category lookup for each article. */
 public function query(?int $author=null):Builder{
  $shortCategories=Category::whereIn('slug',['shorts','demo-shorts'])->pluck('id')->all();
  $q=Article::query()->where('is_short',false)
   ->where(fn($b)=>$b->whereNull('demo_media_type')->orWhere('demo_media_type','<>','shorts'));
  if($shortCategories)$q->where(fn($b)=>$b->whereNull('youtube_id')->orWhereNotIn('category_id',$shortCategories));
  if($author!==null)$q->where('user_id',$author);
  return $q->selectRaw('status, COUNT(*) AS total')->groupBy('status');
 }
 public function live(?int $author=null):array{
  $grouped=$this->query($author)->toBase()->pluck('total','status');
  $counts=['all'=>(int)$grouped->sum()];
  foreach(self::STATUSES as $status)$counts[$status]=(int)($grouped[$status]??0);
  return $counts;
 }
 public function get(?int $author=null):array{
  $site=app(CurrentSite::class)->id();
  // Cache only within the authorized scope chosen by the controller.
  $scope=$author===null?'publisher':'author:'.$author;
  try{
   $revision=Cache::get(self::revisionKey($site),'initial');
   $key='newsroom:counts:v1:'.$site.':'.$scope.':'.$revision;
   $cached=Cache::get($key);
   if(is_array($cached)&&isset($cached['all'])&&count($cached)===6)return $cached;
  }catch(\Throwable){return $this->live($author);}
  $counts=$this->live($author);
  // A concurrent invalidation changes the revision key, so an older read cannot
  // overwrite the active generation. Bulk SQL imports are covered by the TTL.
  try{Cache::put($key,$counts,self::TTL);}catch(\Throwable){}
  return $counts;
 }
}
