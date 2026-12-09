<?php
namespace App\Editorial;

use App\Models\{Article,Category};
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Fast bounded candidate selection; the existing public scope still validates every returned row. */
final class ShortsFeed{
 public function candidates(int $limit=4):Builder{
  $limit=max(1,min(60,$limit));
  $now=now();
  $branch=fn()=>Article::visible()->where('published_at','<=',$now)
   ->select('articles.id','articles.published_at')->latest('published_at')->orderByDesc('id')->limit($limit);
  // Each arm is limited independently so a sparse Shorts feed need not
  // traverse the entire public news timeline. The top N of the union is
  // necessarily contained in the top N of each arm (same total ordering).
  $arms=[
   $branch()->where('is_short',true),
   $branch()->where('demo_media_type','shorts'),
  ];
  foreach(['shorts','demo-shorts'] as $slug){
   // The tenant-scoped unique slug lookup is a scalar subquery, not a
   // cross-tenant join or an archive-wide OR predicate.
   $category=Category::where('slug',$slug)->select('id')->limit(1);
   $arms[]=$branch()->where('category_id','=',$category->toBase())->whereNotNull('youtube_id');
  }
  $union=null;
  foreach($arms as $i=>$arm){
   $part=DB::query()->fromSub($arm->toBase(),'short_arm_'.$i)->select('id','published_at');
   if($union===null)$union=$part;
   else $union->unionAll($part);
  }
  return DB::query()->fromSub($union,'short_candidates')->select('id','published_at')
   ->distinct()->orderByDesc('published_at')->orderByDesc('id')->limit($limit);
 }
 public function rows(bool $english,int $limit=4,bool $hydrate=true):Collection{
  $query=Article::visible()->shorts()->with(['category','user','outputs'])->latest('published_at')->orderByDesc('id');
  if(!$hydrate)$query->setEagerLoads([]);
  return app(PublicFeed::class)->rows($query,'shorts',$limit,$english,
   fn()=>$this->candidates($limit)->pluck('id')->all());
 }
}
