<?php
namespace App\Themes;

use App\Models\{Article,Category};
use App\Editorial\PublicFeed;
use Illuminate\Database\Eloquent\Collection;

/** One bounded public feed; never mixes tenants or editions. */
final class ProvinceNews{
 public const NE=['koshi'=>'कोशी','madhesh'=>'मधेश','bagmati'=>'बागमती','gandaki'=>'गण्डकी','lumbini'=>'लुम्बिनी','karnali'=>'कर्णाली','sudurpashchim'=>'सुदूरपश्चिम'];
 public function feed(array $design,bool $english):array{
  $mapping=$design['province_categories']??[];
  $categories=Category::where(fn($q)=>$q->whereIn('slug',array_merge(array_keys(NepalHd::PROVINCES),array_map(fn($slug)=>'province-'.$slug,array_keys(NepalHd::PROVINCES))))->orWhereIn('id',array_values($mapping)))->get();
  $byId=$categories->keyBy('id');$bySlug=$categories->keyBy('slug');$provinces=[];
  foreach(NepalHd::PROVINCES as $slug=>$label){
   $cat=isset($mapping[$slug])?$byId->get((int)$mapping[$slug]):($bySlug->get($slug)??$bySlug->get('province-'.$slug));
   if($cat)$provinces[$slug]=$cat;
  }
  $choice=request()->query('province');
  $selected=is_string($choice)&&isset($provinces[$choice])?$choice:null;
  $ids=array_values(array_unique(array_map(fn($c)=>(int)$c->id,$selected?[$provinces[$selected]]:$provinces)));
  sort($ids);
  $stories=new Collection;
  if($ids){
   $query=Article::visible()->newsOnly()->forEdition($english)
    ->where(function($q)use($ids){foreach($ids as $id)$q->orWhere(fn($b)=>$b->inCategory($id));})
    ->with(['category','user','outputs'=>fn($q)=>$q->where('kind','translation')->whereNotNull('approved_at')])
    ->latest('published_at')->orderByDesc('id');
   $stories=app(PublicFeed::class)->rows($query,'province-news:'.implode(',',$ids),6,$english);
  }
  return compact('provinces','selected','stories');
 }
}
