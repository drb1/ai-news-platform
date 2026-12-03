<?php
namespace App\Editorial;
use Illuminate\Support\Str;
class ArticleText {
 public static function html(string $body,string $format='markdown'):string{
  if($format==='plain')return '<p>'.nl2br(e($body),false).'</p>';
  if($format==='html')return self::sanitize($body);
  return self::sanitize(Str::markdown($body,['html_input'=>'strip','allow_unsafe_links'=>false,'max_nesting_level'=>12]));
 }
 public static function editorHtml(string $body,string $format):string{
  if($format!=='plain')return self::html($body,$format);
  return implode('',array_map(fn($p)=>'<p>'.nl2br(e($p),false).'</p>',preg_split('/\R\s*\R/u',trim($body),-1,PREG_SPLIT_NO_EMPTY)));
 }
 public static function sanitize(string $body):string{
  $doc=new \DOMDocument('1.0','UTF-8');
  $doc->loadHTML('<?xml encoding="UTF-8"><!doctype html><html><body>'.$body.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
  $root=$doc->getElementsByTagName('body')->item(0);
  return $root?self::children($root):'';
 }
 private static function children(\DOMNode $node,int $depth=0):string{
  if($depth>40)return '';
  $out='';
  foreach($node->childNodes as $child){
   if($child instanceof \DOMText){$out.=e($child->nodeValue);continue;}
   if(!$child instanceof \DOMElement)continue;
   $tag=strtolower($child->tagName);
   if(in_array($tag,['script','style','iframe','object','embed','svg','math','template','form','input','img','video','audio','link','meta'],true))continue;
   $inner=self::children($child,$depth+1);
   $tag=match($tag){'div'=>'p','b'=>'strong','i'=>'em','strike'=>'s',default=>$tag};
   if($tag==='br'||$tag==='hr'){$out.='<'.$tag.'>';continue;}
   if($tag==='a'){
    $href=trim($child->getAttribute('href'));
    if(!preg_match('~^https?://[^\s]+$~iD',$href)||!filter_var($href,FILTER_VALIDATE_URL)){$out.=$inner;continue;}
    $out.='<a href="'.e($href).'" rel="noopener noreferrer">'.$inner.'</a>';continue;
   }
   $out.=in_array($tag,['p','h2','h3','h4','strong','em','u','s','ul','ol','li','blockquote','pre','code'],true)?'<'.$tag.'>'.$inner.'</'.$tag.'>':$inner;
  }
  return $out;
 }
 // Reading time is a rough estimate at 200 words per minute in either edition.
 public static function readingMinutes(string $body,string $format='plain'):int{
  $text=self::plain($body,$format);
  $words=preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}\x{200C}\x{200D}]*(?:[\x{0027}\x{2019}-][\p{L}\p{N}][\p{L}\p{M}\p{N}\x{200C}\x{200D}]*)*/u',$text);
  return max(1,(int)ceil(($words?:0)/200));
 }
 public static function plain(string $body,string $format='markdown'):string{
  if($format==='plain')return $body;
  $html=preg_replace('~</(?:p|h[2-4]|li|blockquote|pre)>|<br\s*/?>~i',"\n",self::html($body,$format));
  return trim(html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 }
}
