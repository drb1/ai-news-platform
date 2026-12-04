<?php
namespace App\Import;

/** Source comparison never compares against or overwrites editorial changes on target. */
final class MigrationFingerprint{
 private static function canonical(mixed $value):mixed{
  if(!is_array($value))return $value;
  if(!array_is_list($value))ksort($value);
  foreach($value as &$v)$v=self::canonical($v);
  unset($v);return $value;
 }
 public static function of(array $row):string{
  $legacy=$row['legacy_data']??[];
  unset($legacy['source_fingerprint'],$legacy['historical_statistics'],$legacy['metadata']['post_views_count'],$legacy['metadata']['views']);
  $taxonomy=$legacy['taxonomy']??[];usort($taxonomy,fn($a,$b)=>strcmp($a['taxonomy'],$b['taxonomy'])?:($a['id']<=>$b['id']));$legacy['taxonomy']=$taxonomy;
  $comments=$row['comments']??[];usort($comments,fn($a,$b)=>$a['id']<=>$b['id']);
  $fields=array_intersect_key($row,array_flip(['legacy_id','slug','title','body','source_language','published_at','author_name','category_slug','category_name','seo_description','image','has_image','inline','unresolved_inline','image_credit','youtube_id']));
  $fields['legacy_data']=$legacy;$fields['comments']=$comments;
  return hash('sha256',json_encode(self::canonical($fields),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
 }
}
