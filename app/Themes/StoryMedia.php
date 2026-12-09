<?php
namespace App\Themes;

use App\Models\Article;

/** Shared presentation only: never exposes private media paths. */
final class StoryMedia{
 public static function logo():string{
  $design=app(Design::class);
  $settings=$design->current();
  $key='story.logo.'.app(\App\Tenancy\CurrentSite::class)->id().'.'.($settings['logo_id']??0).'.'.(int)$design->preview();
  if(!request()->attributes->has($key)){
   $url=$design->logo($settings)?route($design->preview()?'design.draftLogo':'design.logo',$design->preview()?[]:['w'=>320],false):'/images/news-placeholder.svg';
   request()->attributes->set($key,$url);
  }
  return request()->attributes->get($key);
 }
 public static function thumbnail(Article $article,bool $preferVideo=false,?bool $english=null):array{
  $english??=Edition::english();
  $logo=self::logo();
  $image=$article->editionImage($english);
  $photo=$image?route('article.image',['article'=>$article->slug,'edition'=>$english?'en':'ne'],false):null;
  $youtube=is_string($article->youtube_id)&&preg_match('/^[A-Za-z0-9_-]{11}$/D',$article->youtube_id)?'https://i.ytimg.com/vi/'.$article->youtube_id.'/hqdefault.jpg':null;
  $sources=array_values(array_unique(array_filter($preferVideo?[$youtube,$photo,$logo,'/images/news-placeholder.svg']:[$photo,$youtube,$logo,'/images/news-placeholder.svg'])));
  return ['src'=>$sources[0],'fallbacks'=>array_slice($sources,1),'logo'=>$logo,'is_logo'=>$sources[0]===$logo||$sources[0]==='/images/news-placeholder.svg'];
 }
}
