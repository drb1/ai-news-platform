<?php
namespace App\Editorial;

use App\Models\{Article,MediaAsset};
use App\Themes\Design;

final class ArticleBlocks{
 private const INLINE_SLOTS=['article_inline_1','article_inline_2'];

 /** Prefer the published, running placements when arranging image-rich articles. */
 public function forReader(Article $article,string $body,bool $english):array{
  return $this->build($article,$body,$english,true);
 }

 public function build(Article $article,string $body,bool $english,bool $visibleOnly=false):array{
  $format=$article->editionFormat($english);
  if($format==='plain')$html=implode('',array_map(fn($p)=>'<p>'.nl2br(e($p),false).'</p>',preg_split('/\R\s*\R/u',trim($body),-1,PREG_SPLIT_NO_EMPTY)));
  else $html=ArticleText::html($body,$format);
  $doc=new \DOMDocument('1.0','UTF-8');$doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
  $root=$doc->getElementsByTagName('body')->item(0);$nodes=[];
  foreach($root?->childNodes??[] as $n){if($n instanceof \DOMElement||($n instanceof \DOMText&&trim($n->nodeValue)!==''))$nodes[]=$doc->saveHTML($n);}

  // Resolve tenant-owned image assets once, then retain their original editorial positions.
  // A photo-only article can have no text nodes: its images still form content blocks.
  $total=count($nodes);$media=$article->editionImages($english);$mediaByPosition=[];
  $assets=$media?MediaAsset::images()->whereIn('id',array_column($media,'asset_id'))->get()->keyBy('id'):collect();
  foreach($media as $m){
   if(!is_array($m)||!$assets->has((int)($m['asset_id']??0)))continue;
   $mediaByPosition[max(0,min($total,(int)($m['after']??0)))][]=$m;
  }
  $blocks=[];
  $appendImages=function(int $pos)use(&$blocks,$mediaByPosition,$assets,$english){
   foreach($mediaByPosition[$pos]??[] as $m){
    $asset=$assets->get((int)$m['asset_id']);
    $blocks[]=['type'=>'image','asset'=>$asset,'caption'=>$english?(($m['caption_en']??'')?:($m['caption']??'')):(($m['caption']??'')?:($m['caption_en']??''))];
   }
  };
  $appendImages(0);
  foreach($nodes as $i=>$html){$blocks[]=['type'=>'text','html'=>$html];$appendImages($i+1);}

  // Plan adverts only after expanding each image into a separate visible content block.
  $images=[];
  foreach($blocks as $i=>$block)if($block['type']==='image')$images[]=$i;
  $slots=$visibleOnly&&$images&&count($blocks)>1?$this->visibleSlots():self::INLINE_SLOTS;
  $positions=$this->adPositions(count($blocks),$images,$slots);
  $result=[];
  foreach($blocks as $i=>$block){
   $result[]=$block;
   if(isset($positions[$i+1]))$result[]=['type'=>'ad','slot'=>$positions[$i+1]];
  }
  return $result;
 }

 private function visibleSlots():array{
  $service=app(PublicAdvertisements::class);$design=app(Design::class)->current();
  $enabled=$service->enabledSlots($design);$demo=DemoNews::allowed();
  // banners() reuses its tenant-scoped live request snapshot, including campaign dates/status.
  return array_values(array_filter(self::INLINE_SLOTS,fn($slot)=>in_array($slot,$enabled,true)&&($demo||$service->banners($slot,$design)->isNotEmpty())));
 }

 /** Gap numbers are one-based: 1 means after the first content block. */
 private function adPositions(int $total,array $images,array $slots):array{
  $count=min(count($slots),max(0,$total-1));
  if($count===0)return [];
  $slots=array_slice($slots,0,$count);
  $targets=$count===1?[max(1,intdiv($total,2))]:[max(1,intdiv($total,3)),max(2,intdiv(2*$total,3))];

  // Prefer gaps directly between consecutive photos. If text separates two photos,
  // the gap immediately after the earlier photo is still inside that photo sequence.
  $gaps=[];
  for($i=0;$i+1<count($images);$i++){
   $gap=$images[$i]+1;
   $gaps[$gap]=$images[$i+1]===$gap;
  }

  if(!$gaps)$positions=$targets;
  elseif(count($gaps)===1&&$count===2){
   $gap=array_key_first($gaps);
   // Keep the photo gap, and use the more distant ordinary content gap for slot two.
   $positions=[$gap,abs($targets[0]-$gap)>abs($targets[1]-$gap)?$targets[0]:$targets[1]];
  }else{
   $positions=[];
   foreach($targets as $target){
    $candidates=array_keys($gaps);
    usort($candidates,fn($a,$b)=>((int)$gaps[$b]<=>(int)$gaps[$a])?:((abs($a-$target)<=>abs($b-$target))?:($a<=>$b)));
    $gap=$candidates[0];$positions[]=$gap;unset($gaps[$gap]);
   }
  }
  sort($positions,SORT_NUMERIC);
  return array_combine($positions,$slots);
 }
}
