<?php
namespace App\Import;

use App\Models\Category;
use App\Themes\{NepalHd,ProvinceNews};
use Illuminate\Support\Str;

final class WordPressCategories{
 public static function terms(array $legacy,bool $provinceOnly=false):array{
  $terms=[];
  foreach($legacy['taxonomy']??[] as $term){
   if(!is_array($term)||($term['taxonomy']??null)!=='category'||(int)($term['id']??0)<1||!is_string($term['name']??null)||!is_string($term['slug']??null))continue;
   $name=trim($term['name']);if($name==='')continue;
   $slug=Str::slug(rawurldecode($term['slug']));if($slug===''||strlen($slug)>100)$slug='wp-category-'.(int)$term['id'];
   $province=str_starts_with($slug,'province-')?substr($slug,9):$slug;
   $label=NepalHd::PROVINCES[$province]??null;
   if($provinceOnly&&!$label)continue;
   $terms[$slug]=['name_ne'=>$label?ProvinceNews::NE[$province]:mb_substr($name,0,255),'name_en'=>$label??mb_substr($name,0,255)];
  }
  return $terms;
 }
 public static function plan(array $legacy,int $primary,array $current,bool $provinceOnly=false):array{
  $terms=self::terms($legacy,$provinceOnly);
  $existing=Category::whereIn('slug',array_keys($terms))->get()->keyBy('slug');
  $ids=array_values(array_unique(array_filter(array_map('intval',$current),fn($id)=>$id>0&&$id!==$primary)));
  $missing=[];$overflow=0;
  foreach($terms as $slug=>$names){
   $cat=$existing->get($slug);
   if($cat&&((int)$cat->id===$primary||in_array((int)$cat->id,$ids,true)))continue;
   if(count($ids)+count($missing)>=30){$overflow++;continue;}
   $missing[$slug]=$names;
  }
  return ['current'=>$ids,'missing'=>$missing,'overflow'=>$overflow];
 }
 public static function apply(array $plan):array{
  $ids=$plan['current'];
  foreach($plan['missing'] as $slug=>$names)$ids[]=(int)Category::firstOrCreate(['slug'=>$slug],$names)->id;
  return array_values(array_unique($ids));
 }
}
