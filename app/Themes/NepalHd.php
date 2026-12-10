<?php
namespace App\Themes;

use App\Models\{Article,Category};
use App\Editorial\PublicFeed;
use Illuminate\Database\Eloquent\Collection;

/** Fixed editorial layout with tenant-owned categories and visibility-checked feeds. */
final class NepalHd{
 public const PROVINCES=['koshi'=>'Koshi','madhesh'=>'Madhesh','bagmati'=>'Bagmati','gandaki'=>'Gandaki','lumbini'=>'Lumbini','karnali'=>'Karnali','sudurpashchim'=>'Sudurpashchim'];
 public const TOPICS=['politics','business','sports','world','technology','health','culture','entertainment','travel'];
 public function feeds(array $design,bool $english):array{
  $categories=Category::orderBy('id')->get();
  $bySlug=$categories->keyBy('slug');$byId=$categories->keyBy('id');
  $mapping=$design['province_categories']??[];
  $provinces=[];
  foreach(self::PROVINCES as $slug=>$label){
   $cat=isset($mapping[$slug])?$byId->get((int)$mapping[$slug]):($bySlug->get($slug)??$bySlug->get('province-'.$slug));
   if($cat)$provinces[$slug]=$cat;
  }
  $query=Article::visible()->newsOnly()->forEdition($english)->with(['category','user'])->latest('published_at')->orderByDesc('id');
  $read=fn($q,$key,$limit)=>app(PublicFeed::class)->rows($q,'nepal-hd:'.$key,$limit,$english);
  $province=request()->query('province');
  $selected=is_string($province)&&isset($provinces[$province])?$province:null;
  $tiles=[];
  foreach($provinces as $slug=>$cat)$tiles[$slug]=$read((clone $query)->inCategory($cat->id),'province:'.$cat->id,1)->first();
  $regional=clone $query;
  if($selected)$regional->inCategory($provinces[$selected]->id);
  elseif($provinces)$regional->where(function($q)use($provinces){foreach($provinces as $cat)$q->orWhere(fn($v)=>$v->inCategory($cat->id));});
  $regionStories=$provinces?$read($regional,'region:'.implode(',',array_map(fn($c)=>$c->id,$selected?[$provinces[$selected]]:$provinces)),6):new Collection;
  $latest=$read(clone $query,'latest',9);
  $national=$bySlug->get('nepal');
  $lead=$national?$read((clone $query)->inCategory($national->id),'national:'.$national->id,1)->first():null;
  $lead??=$latest->first();
  $stack=$latest->reject(fn($a)=>$lead&&$a->id===$lead->id)->take(4);
  $topics=[];
  foreach(self::TOPICS as $slug){
   if(!$cat=$bySlug->get($slug))continue;
   $stories=$read((clone $query)->inCategory($cat->id),'topic:'.$cat->id,3);
   if($stories->isNotEmpty())$topics[]=['category'=>$cat,'stories'=>$stories];
  }
  return compact('provinces','tiles','selected','regionStories','latest','lead','stack','topics');
 }
}
