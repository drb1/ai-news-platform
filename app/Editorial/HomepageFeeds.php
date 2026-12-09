<?php
namespace App\Editorial;

use App\Models\{Article,Category};
use App\Themes\{Design,HomepageBuilder};
use Illuminate\Database\Eloquent\Collection;

/** Request-local feed assembly. Persist only candidate IDs via PublicFeed. */
final class HomepageFeeds{
 public function latest(bool $english,bool $hydrate=true):Collection{
  $q=Article::visible()->newsOnly()->forEdition($english)->with(['category','user'])->latest('published_at')->orderByDesc('id');
  if(!$hydrate)$q->setEagerLoads([]);
  return app(PublicFeed::class)->rows($q,'latest',12,$english);
 }
 public function popular(bool $english,bool $hydrate=true):Collection{
  $q=Article::visible()->newsOnly()->forEdition($english)->where('views','>',0)->with(['category','user'])->orderByDesc('views')->latest('published_at')->orderByDesc('id');
  if(!$hydrate)$q->setEagerLoads([]);
  return app(PublicFeed::class)->rows($q,'popular',6,$english);
 }
 public function section(Category $cat,array $section,bool $english,bool $hydrate=true):array{
  $layout=$section['layout'];
  if(in_array($cat->slug,['culture','demo-culture'],true)&&$layout==='grid')$layout='rows';
  $limit=match($layout){'rows','shorts','feature','grid4'=>4,'spotlight'=>6,'wide','video_showcase'=>5,default=>6};
  $q=$cat->articles()->visible()->newsOnly()->forEdition($english)
   ->when(in_array($layout,['video','shorts'],true),fn($q)=>$q->where(fn($v)=>$v->whereNotNull('youtube_id')->when(DemoNews::allowed(),fn($v)=>$v->orWhere(fn($demo)=>$demo->where('is_demo',true)->where('demo_media_type',$layout)))))
   ->with(['category','user'])->latest('published_at')->orderByDesc('id');
  if($layout==='video_showcase')$q->whereNotNull('youtube_id')->where('is_demo',false)->with('outputs');
  if(!$hydrate)$q->getQuery()->setEagerLoads([]);
  if($layout!=='video_showcase')return ['layout'=>$layout,'stories'=>app(PublicFeed::class)->rows($q,'section:'.$cat->id.':'.$layout,$limit,$english)];
  if(config('lnn.homepage_video_selection',true)){
   $stories=app(HomepageVideoSelection::class)->choose($q->getQuery(),5,!empty($section['video_featured_id'])?(int)$section['video_featured_id']:null);
   return ['layout'=>$layout,'stories'=>$stories];
  }
  $valid=static fn($a)=>is_string($a->youtube_id)&&preg_match('/^[A-Za-z0-9_-]{11}$/D',$a->youtube_id);
  $pinned=!empty($section['video_featured_id'])?(clone $q)->whereKey((int)$section['video_featured_id'])->first():null;
  $stories=new Collection;
  if($pinned&&$valid($pinned))$stories->push($pinned);
  foreach((clone $q)->lazy(50) as $candidate){
   if($valid($candidate)&&!$stories->contains('youtube_id',$candidate->youtube_id))$stories->push($candidate);
   if($stories->count()>=5)break;
  }
  return ['layout'=>$layout,'stories'=>$stories];
 }
 public function build(Collection $headlines,array $design,bool $english):array{
  $dynamic=HomepageBuilder::enabled($design);
  $blocks=$dynamic?HomepageBuilder::blocks($design):$design['sections'];
  $types=$dynamic?array_column($blocks,'type'):[];
  $lead=$design['template']==='lead';
  $hero=($dynamic?in_array('hero',$types,true):$lead)?app(Design::class)->heroVideo($design,false):['id'=>null,'article'=>null];
  $shorts=(!$dynamic||in_array('shorts',$types,true))?app(ShortsFeed::class)->rows($english,4,false):new Collection;
  $popular=(!$dynamic||in_array('popular',$types,true))?$this->popular($english,false):new Collection;
  $latest=new Collection;
  $sections=[];
  if($dynamic||$headlines->isNotEmpty()||($lead&&$hero['id'])){
   if($dynamic?(in_array('latest',$types,true)||in_array('breaking',$types,true)):$lead)$latest=$this->latest($english,false);
   $categories=Category::whereIn('id',collect($blocks)->pluck('category_id')->filter())->get()->keyBy('id');
   foreach($blocks as $index=>$section){
    if($dynamic&&($section['type']??null)!=='category')continue;
    if($section['layout']==='shorts')continue;
    $cat=$categories->get((int)$section['category_id']);
    if($cat)$sections[$index+1]=['category'=>$cat]+$this->section($cat,$section,$english,false);
   }
  }
  // Do not unique() the collection: the same article can be represented by
  // distinct model instances in multiple feeds. Eloquent deduplicates the
  // relation query keys and matches each returned relation to every instance.
  $all=new Collection($headlines->all());
  foreach([$shorts,$popular,$latest] as $group)foreach($group as $article)$all->push($article);
  if($hero['article'])$all->push($hero['article']);
  foreach($sections as $section)foreach($section['stories'] as $article)$all->push($article);
  // Public cards only use approved translations; don't fetch embeddings,
  // pending AI output or other unrelated output kinds.
  $all->load(['category','user','outputs'=>fn($q)=>$q->where('kind','translation')->whereNotNull('approved_at')]);
  return compact('hero','shorts','popular','latest','sections');
 }
}
