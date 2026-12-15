<?php
namespace App\Editorial;

/** Explicit format metadata preserves legacy plain text, even if it contains HTML-like characters. */
final class PublisherPageContent{
 public const FIELDS=['privacy_ne','privacy_en','terms_ne','terms_en','about_ne','about_en','team_ne','team_en','contact_ne','contact_en','footer_description_ne','footer_description_en'];
 public static function format(array $profile,string $field):string{
  return ($profile['profile_formats'][$field]??'plain')==='html'?'html':'plain';
 }
 public static function html(array $profile,string $field):string{
  $body=$profile[$field]??'';
  if(!is_string($body)||trim($body)==='')return '';
  return ArticleText::editorHtml($body,self::format($profile,$field));
 }
 public static function merge(array $profile,array $data):array{
  $formats=is_array($profile['profile_formats']??null)?$profile['profile_formats']:[];
  $submitted=$data['profile_formats']??[];
  unset($data['profile_formats']);
  foreach(self::FIELDS as $field){
   if(!array_key_exists($field,$data))continue;
   $format=($submitted[$field]??'plain')==='html'?'html':'plain';
   if($format==='html'&&is_string($data[$field])){
    $data[$field]=ArticleText::sanitize($data[$field]);
    if(ArticleText::plain($data[$field],'html')==='')$data[$field]=null;
   }
   $formats[$field]=$format;
  }
  return array_replace($profile,$data,['profile_formats'=>$formats]);
 }
}
