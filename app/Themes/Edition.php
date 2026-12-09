<?php
namespace App\Themes;
use App\Models\{Article,Category};
use Carbon\CarbonInterface;
final class Edition {
 public static function english():bool{if(request()->routeIs('legacy','legacy.en','legacy.ne')){$a=request()->route('article');return request()->routeIs('legacy.en')||(request()->routeIs('legacy')&&$a instanceof Article&&$a->sourceLanguage()==='en');}return request()->routeIs('home.en','shorts.en','category.en','search.en','article.en','about.en','team.en','contact.en','privacy.en','terms.en');}
 public static function say(string $ne,string $en):string{return self::english()?$en:$ne;}
 public static function route(string $name,mixed $parameters=[]):string{if($name==='article'&&$parameters instanceof Article)return $parameters->publicUrl(self::english());return route(self::english()?$name.'.en':$name,$parameters);}
 public static function category(Category $category):string{return self::say($category->name_ne,$category->name_en);}
 public static function title(Article $article):string{return $article->editionTitle(self::english());}
 public static function body(Article $article):string{return \App\Editorial\ArticleText::plain($article->editionBody(self::english()),$article->editionFormat(self::english()));}
 public static function timezone():string{
  $zone=app(\App\Tenancy\CurrentSite::class)->get()->publisher_profile['timezone']??'UTC';
  // The IANA identifier set is immutable within the PHP process. Keep only
  // that shared set, never a tenant's selected timezone.
  static $validZones=null;
  $validZones??=array_fill_keys(timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC),true);
  return is_string($zone)&&isset($validZones[$zone])?$zone:'UTC';
 }
 public static function date(CarbonInterface $date,bool $long=false,bool $time=false):string{
  $d=$date->copy()->setTimezone(self::timezone());
  if(self::english())return $d->format($long?'l, j F Y':($time?'j M Y, H:i':'j M Y'));
  $months=['जनवरी','फेब्रुअरी','मार्च','अप्रिल','मे','जुन','जुलाई','अगस्ट','सेप्टेम्बर','अक्टोबर','नोभेम्बर','डिसेम्बर'];
  $days=['आइतबार','सोमबार','मंगलबार','बुधबार','बिहीबार','शुक्रबार','शनिबार'];
  $value=($long?$days[$d->dayOfWeek].', ':'').$d->day.' '.$months[$d->month-1].' '.$d->year.($time?', '.$d->format('H:i'):'');
  return strtr($value,array_combine(str_split('0123456789'),['०','१','२','३','४','५','६','७','८','९']));
 }
 public static function switchUrl(bool $english):string{
  $r=request();$suffix=$english?'.en':'';
  if($r->routeIs('article','article.en','legacy','legacy.en','legacy.ne')){
   $a=$r->route('article');
   if($a instanceof Article && $a->hasEdition($english))return $a->publicUrl($english);
   return route('home'.$suffix);
  }
  if($r->routeIs('shorts','shorts.en'))return route('shorts'.$suffix);
  if($r->routeIs('category','category.en'))return route('category'.$suffix,$r->route('category')->slug);
  if($r->routeIs('search','search.en'))return route('search'.$suffix,['q'=>(string)$r->query('q','')]);
  foreach(['about','team','contact','privacy','terms'] as $page)if($r->routeIs($page,$page.'.en'))return route($page.$suffix);
  return route('home'.$suffix);
 }
 public static function sectionTitle(array $section,Category $category):string{
  if(!self::english())return $section['title']?:$category->name_ne;
  if(!empty($section['title_en']))return $section['title_en'];
  return $category->name_en;
 }
}