<?php
namespace App\Themes;

/** Ordered, versioned blocks live inside the existing draft/published design JSON. */
final class HomepageBuilder
{
 public const MAX_BLOCKS=60;
 public const TYPES=['breaking'=>'Breaking news','headlines'=>'Header news / featured headlines','hero'=>'Featured video','shorts'=>'Short videos','latest'=>'Latest news','popular'=>'Most read','province'=>'Province news (7 provinces)','category'=>'Category section','ad'=>'Banner / advertisement placement'];
 public const SINGLETONS=['breaking','headlines','hero','shorts','latest','popular','province'];
 public static function enabled(array $design):bool{return ($design['homepage_mode']??'legacy')==='blocks';}
 public static function customSlot(string $id):string{return 'hb_'.$id;}
 public static function validSlot(string $slot):bool{return preg_match('/^hb_[a-f0-9]{24}$/D',$slot)===1;}
 public static function blocks(array $design):array{return is_array($design['homepage_blocks']??null)?array_slice($design['homepage_blocks'],0,self::MAX_BLOCKS):[];}
 public static function placements(array $design):array{
  if(!self::enabled($design))return [];
  $result=[];
  foreach(self::blocks($design) as $block)if(($block['type']??null)==='ad'&&is_string($block['placement']??null)){
   $slot=$block['placement'];
   if(self::validSlot($slot)||in_array($slot,self::legacyPlacements(),true))$result[$slot]=($block['title_en']??'')?:(($block['title']??'')?:ucfirst(str_replace('_',' ',$slot)));
  }
  return $result;
 }
 public static function legacyPlacements():array{
  return array_values(array_filter(array_merge(Design::SLOTS,Design::READER_SLOTS,Design::VERTICAL_SLOTS),fn($slot)=>str_starts_with($slot,'home_')));
 }
 /** Existing placements stay assignable until the publisher explicitly publishes a new layout. */
 public static function campaignPlacements(Design $design):array{
  $row=$design->record();$slots=[];
  foreach(Design::allSlots() as $slot)$slots[$slot]=ucfirst(str_replace('_',' ',$slot));
  foreach([$row?->published??[],$row?->draft??[]] as $settings)foreach(self::placements($settings) as $key=>$label)$slots[$key]=$label;
  return $slots;
 }
 /** Suggest a starting layout; never silently change an existing public design. */
 public static function suggested(array $d,iterable $categories=[]):array{
  if(!empty($d['homepage_blocks'])&&is_array($d['homepage_blocks']))return self::blocks($d);
  $out=[];$add=function($type,$settings=[])use(&$out){$out[]=array_replace(['id'=>bin2hex(random_bytes(12)),'type'=>$type,'title'=>'','title_en'=>'','layout'=>'grid','category_id'=>null,'video_autoplay'=>true,'video_featured_id'=>null],$settings);};
  $ad=function($slot)use($d,$add){if(in_array($slot,array_merge($d['slots']??[],$d['reader_slots']??[],$d['vertical_slots']??[]),true))$add('ad',['placement'=>$slot,'title_en'=>ucfirst(str_replace('_',' ',$slot))]);};
  if(($d['template']??null)==='nepal-hd')$add('province');
  $add('breaking');$ad('home_after_breaking_1');$ad('home_after_breaking_2');$add('headlines');$ad('home_before_video');$add('hero');$ad('home_after_video');$add('shorts');$ad('home_top');$add('latest');$ad('home_between');if(($d['template']??null)!=='nepal-hd'&&($d['province_news_enabled']??false))$add('province');
  $sections=$d['sections']??[];
  if(($d['template']??null)==='nepal-hd'&&!$sections){
   $bySlug=collect($categories)->keyBy('slug');
   foreach(NepalHd::TOPICS as $slug)if($cat=$bySlug->get($slug))$sections[]=['category_id'=>$cat->id,'layout'=>'grid'];
  }
  foreach($sections as $index=>$section){
   if(($section['layout']??'')==='shorts')continue;
   $add('category',$section);$ad('home_after_'.($index+1));$ad('home_after_'.($index+1).'_extra');
  }
  $add('popular');$ad('home_vertical');$ad('home_bottom');
  return $out;
 }
 /** Only validated values enter the saved JSON. Stable IDs keep ad slots attached during reorder. */
 public static function normalize(array $rows):array{
  $blocks=[];$ids=[];$types=[];$slots=[];
  foreach($rows as $row){
   $id=$row['id'];$type=$row['type'];
   if(isset($ids[$id])||(in_array($type,self::SINGLETONS,true)&&isset($types[$type])))throw \Illuminate\Validation\ValidationException::withMessages(['homepage_blocks'=>'Block IDs and built-in components must be unique.']);
   $ids[$id]=true;$types[$type]=true;
   $block=['id'=>$id,'type'=>$type,'title'=>$row['title']??'','title_en'=>$row['title_en']??''];
   if($type==='category'){
    if(empty($row['category_id']))throw \Illuminate\Validation\ValidationException::withMessages(['homepage_blocks'=>'Choose a category for every category block.']);
    $block+=['category_id'=>(int)$row['category_id'],'layout'=>$row['layout']??'grid','video_autoplay'=>(bool)($row['video_autoplay']??true),'video_featured_id'=>isset($row['video_featured_id'])?(int)$row['video_featured_id']:null];
   }
   if($type==='ad'){
    $slot=$row['placement']??'';
    if($slot===''||$slot==='custom')$slot=self::customSlot($id);
    if($slot!==self::customSlot($id)&&!in_array($slot,self::legacyPlacements(),true))throw \Illuminate\Validation\ValidationException::withMessages(['homepage_blocks'=>'Invalid advertisement placement.']);
    if(isset($slots[$slot]))throw \Illuminate\Validation\ValidationException::withMessages(['homepage_blocks'=>'Use each advertisement placement once; it displays every active campaign automatically.']);
    $slots[$slot]=true;$block['placement']=$slot;
   }
   $blocks[]=$block;
  }
  return $blocks;
 }
}
