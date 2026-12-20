<?php
namespace App\Editorial;
use App\Models\{Article,MediaAsset};
final class ArticleBlocks{
 public function build(Article $article,string $body,bool $english):array{
  $format=$article->editionFormat($english);
  if($format==='plain')$html=implode('',array_map(fn($p)=>'<p>'.nl2br(e($p),false).'</p>',preg_split('/\R\s*\R/u',trim($body),-1,PREG_SPLIT_NO_EMPTY)));
  else $html=ArticleText::html($body,$format);
  $doc=new \DOMDocument('1.0','UTF-8');$doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
  $root=$doc->getElementsByTagName('body')->item(0);$nodes=[];foreach($root?->childNodes??[] as $n){if($n instanceof \DOMElement||($n instanceof \DOMText&&trim($n->nodeValue)!==''))$nodes[]=$doc->saveHTML($n);}
  $total=count($nodes);if(!$total)return [];
  $media=$article->editionImages($english);$mediaByPosition=[];$assets=MediaAsset::images()->whereIn('id',array_column($media,'asset_id'))->get()->keyBy('id');
  foreach($media as $m)$mediaByPosition[max(0,min($total,(int)$m['after']))][]=$m;
  $blocks=[];$adPositions=$total>=3?[max(1,(int)floor($total/3))=>'article_inline_1',max(2,(int)floor(2*$total/3))=>'article_inline_2']:($total>=2?[1=>'article_inline_1']:[]);
  $appendImages=function(int $pos)use(&$blocks,$mediaByPosition,$assets,$english){foreach($mediaByPosition[$pos]??[] as $m){if(!$assets->has((int)$m['asset_id']))continue;$asset=$assets->get((int)$m['asset_id']);$blocks[]=['type'=>'image','asset'=>$asset,'caption'=>$english?(($m['caption_en']??'')?:($m['caption']??'')):(($m['caption']??'')?:($m['caption_en']??''))];}};
  $appendImages(0);
  foreach($nodes as $i=>$html){$pos=$i+1;$blocks[]=['type'=>'text','html'=>$html];$appendImages($pos);if(isset($adPositions[$pos]))$blocks[]=['type'=>'ad','slot'=>$adPositions[$pos]];}
  return $blocks;
 }
}
