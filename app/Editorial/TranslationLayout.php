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