<?php
namespace App\Editorial;
use App\Models\Article;
use DOMDocument;
use DOMText;
use DOMNode;
use RuntimeException;
/** Translate text only. The source DOM owns all markup, URLs and content block positions. */
final class TranslationLayout{
 private DOMDocument $doc;
 private DOMNode $root;
 private array $nodes=[];
 public function __construct(Article $article){
  $this->doc=new DOMDocument('1.0','UTF-8');
  $this->doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.ArticleText::editorHtml($article->body,$article->body_format??'plain').'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
  $this->root=$this->doc->getElementsByTagName('body')->item(0);
  $this->collect($this->root);
 }
 private function collect(DOMNode $node):void{
  foreach($node->childNodes as $child){
   if($child instanceof DOMText){if(preg_match('/\S/u',$child->nodeValue))$this->nodes[]=$child;}
   elseif($child instanceof \DOMElement)$this->collect($child);
  }
 }
 public function segments():array{return array_map(fn($n)=>$n->nodeValue,$this->nodes);}
 public function keyedSegments():array{
  $out=[];foreach($this->segments() as $i=>$text)$out['segment_'.($i+1)]=$text;
  return $out;
 }
 public function responseSchema():array{
  $props=[];foreach($this->keyedSegments() as $key=>$text)$props[$key]=['type'=>'string'];
  return ['type'=>'object','properties'=>(object)$props,'required'=>array_keys($props),'additionalProperties'=>false];
 }
 public function renderResponse(array $segments):string{
  // Positional arrays are retained for compatibility with already generated/test responses.
  if(array_is_list($segments))return $this->render($segments);
  $expected=$this->keyedSegments();
  if(count($segments)!==count($expected)||array_diff_key($expected,$segments)||array_diff_key($segments,$expected))throw new RuntimeException('translation_layout_mismatch');
  $ordered=[];foreach($expected as $key=>$source)$ordered[]=$segments[$key];
  return $this->render($ordered);
 }
 public function render(array $segments):string{
  if(!array_is_list($segments)||count($segments)!==count($this->nodes))throw new RuntimeException('translation_layout_mismatch');
  foreach($this->nodes as $i=>$node){
   $text=$segments[$i];if(!is_string($text)||trim($text)==='')throw new RuntimeException('translation_layout_mismatch');
   // Preserve whitespace at formatting boundaries. DOM text assignment escapes all provider markup.
   preg_match('/^\s*/u',$node->nodeValue,$leading);preg_match('/\s*$/u',$node->nodeValue,$trailing);
   $node->nodeValue=($leading[0]??'').trim($text).($trailing[0]??'');
  }
  $html='';foreach($this->root->childNodes as $child)$html.=$this->doc->saveHTML($child);
  return ArticleText::sanitize($html);
 }
}