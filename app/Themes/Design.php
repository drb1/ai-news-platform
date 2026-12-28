<?php
namespace App\Themes;
use App\Models\{WebsiteDesign,Category,MediaAsset,Article};
use App\Tenancy\CurrentSite;
class Design {
 const TEMPLATES=['lead'=>'Media-led magazine','classic'=>'Classic newspaper','compact'=>'Compact grid','wire'=>'News wire — headline focused','journal'=>'Editorial journal — visual stories','nepal-hd'=>'Nepal News HD — province-first portal'];
 public const HEADLINE_LAYOUTS=['briefing'=>'Daily Briefing — visual lead, video and numbered digest','stack'=>'Classic stacked headlines','image_stack'=>'Featured image + three headlines — image above the first title','featured_stack'=>'Featured Stack — three full-width images with headlines below','featured_mosaic'=>'Featured Mosaic — one large and two smaller images with headlines below'];
 public static function featuredBanner(array $design):bool{return in_array($design['headline_layout']??'briefing',['featured_stack','featured_mosaic'],true);}
 const LAYOUTS=['grid'=>'News grid','feature'=>'Featured + list','video'=>'Video programmes','video_showcase'=>'Video Showcase (1+4)','shorts'=>'Vertical shorts','spotlight'=>'Spotlight with side stories','wide'=>'Full-width feature + cards','grid4'=>'Four-column news grid','rows'=>'Alternating editorial rows'];
 const SLOTS=['home_after_breaking_1','home_after_breaking_2','home_top','home_between','home_bottom','article_top','article_bottom','home_after_1','home_after_2','home_after_3','home_after_4','home_after_5','home_after_6','home_after_7','home_after_8','home_after_1_extra','home_after_2_extra','home_after_3_extra','home_after_4_extra','home_after_5_extra','home_after_6_extra','home_after_7_extra','home_after_8_extra'];
 const CATEGORY_SLOTS=['category_top','category_middle','category_bottom_1','category_bottom_2','category_bottom_3'];
 const READER_SLOTS=['home_before_video','home_after_video','article_inline_1','article_inline_2'];
 const SQUARE_SLOTS=['spotlight_left','spotlight_right'];
 const VERTICAL_SLOTS=['home_vertical','category_vertical','article_vertical','article_vertical_left'];
 public const ARTICLE_VERTICAL_SLOTS=['left'=>'article_vertical_left','right'=>'article_vertical'];
 public static function adLabel(string $slot):string{return $slot==='article_vertical'?'Article vertical right':ucfirst(str_replace('_',' ',$slot));}
 public static function allSlots():array{return array_merge(self::SLOTS,self::CATEGORY_SLOTS,self::SQUARE_SLOTS,self::READER_SLOTS,self::VERTICAL_SLOTS);}
 public static function adSize(string $slot):string{return in_array($slot,self::VERTICAL_SLOTS,true)?'300 × 600 px':(in_array($slot,self::SQUARE_SLOTS,true)?'300 × 300 px':'1200 × 100 px');}
 public const CARD_METADATA=['card_show_category'=>'Category label','card_show_date'=>'Publication date','card_show_author'=>'Author name'];
 public static function cardMetadataDefaults(string $template):array{return array_fill_keys(array_keys(self::CARD_METADATA),$template!=='lead');}
 public static function showCard(string $field):bool{return (bool)(app(self::class)->current()['card_show_'.$field]??false);}
 public const ARTICLE_METADATA=['article_show_category'=>'Category label','article_show_date'=>'Publication date','article_show_author'=>'Author name'];
 public static function articleMetadataDefaults(string $template):array{
  return array_fill_keys(array_keys(self::ARTICLE_METADATA),$template!=='lead');
 }
 public function settings(array $stored=[]):array{
  $defaults=$this->defaults();
  return array_replace($defaults,self::articleMetadataDefaults($stored['template']??$defaults['template']),self::cardMetadataDefaults($stored['template']??$defaults['template']),$stored);
 }
 public function defaults():array{
  $s=app(CurrentSite::class)->get();
  return ['template'=>'lead','name'=>$s->name,'tagline'=>$s->tagline??'','accent'=>'#b4232b','header'=>'#142539','logo_id'=>null,'recovery_placeholder_asset_id'=>$s->publisher_profile['recovery_placeholder_asset_id']??null,'logo_shape'=>'original','logo_trim'=>0,'menu_mode'=>'all','menu'=>[],'sections'=>[],'slots'=>['home_top','article_bottom'],'footer'=>'','show_date'=>true,'hero_youtube_id'=>null,'hero_video_mode'=>'latest','headline_layout'=>'briefing','category_slots'=>self::CATEGORY_SLOTS,'square_slots'=>self::SQUARE_SLOTS,'vertical_slots'=>[],'reader_slots'=>self::READER_SLOTS]+self::articleMetadataDefaults('lead')+self::cardMetadataDefaults('lead');
 }
 /** Select the first item in the newest-published YouTube feed across both editions.
  * No category, featured flag or translation requirement; tenant scope is enforced by Article.
  */
 public function heroVideo(array $d,bool $hydrate=true):array{
  $manual=$d['hero_youtube_id']??null;
  $valid=static fn($id)=>is_string($id)&&preg_match('/^[A-Za-z0-9_-]{11}$/D',$id);
  if(($d['hero_video_mode']??'latest')==='manual'&&$valid($manual))return ['id'=>$manual,'article'=>null];
  if(config('lnn.homepage_video_selection',true)){
   $article=app(\App\Editorial\HomepageVideoSelection::class)->hero($hydrate);
   if($article)return ['id'=>$article->youtube_id,'article'=>$article];
  }else{
   $article=Article::visible()->whereNotNull('youtube_id')->latest('published_at')->orderByDesc('id')->lazy(100)->first(fn($a)=>$valid($a->youtube_id));
   if($article)return ['id'=>$article->youtube_id,'article'=>$hydrate?$article->load(['category','user','outputs']):$article];
  }
  return ['id'=>$valid($manual)?$manual:null,'article'=>null];
 }
 public function record():?WebsiteDesign{return WebsiteDesign::first();}
 public function current():array{
  $request=request();if(!$request->attributes->has('design.current.'.app(CurrentSite::class)->id()))$request->attributes->set('design.current.'.app(CurrentSite::class)->id(),$this->settings($request->attributes->get('design.preview.'.app(CurrentSite::class)->id())??$this->record()?->published??[]));
  $d=$request->attributes->get('design.current.'.app(CurrentSite::class)->id());
  return $d;
 }
 public function preview():bool{return request()->attributes->has('design.preview.'.app(CurrentSite::class)->id());}
 public function menu(array $d){
  $cats=request()->attributes->get('public.menu.categories.'.app(CurrentSite::class)->id());
  if($cats===null){$cats=Category::when(!\App\Editorial\DemoNews::allowed(),fn($q)=>$q->where('slug','not like','demo-%'))->orderBy('id')->get()->keyBy('id');request()->attributes->set('public.menu.categories.'.app(CurrentSite::class)->id(),$cats);}
  return $d['menu_mode']==='all'?$cats:collect($d['menu'])->map(fn($id)=>$cats->get((int)$id))->filter();
 }
 public function logo(array $d):?MediaAsset{
  if(empty($d['logo_id']))return null;
  $key='public.design.logo.'.app(CurrentSite::class)->id().'.'.(int)$d['logo_id'];
  $attributes=request()->attributes;
  if(!$attributes->has($key))$attributes->set($key,MediaAsset::find($d['logo_id']));
  return $attributes->get($key);
 }
 public static function color($value,string $fallback):string{return is_string($value)&&preg_match('/^#[0-9a-f]{6}$/iD',$value)?$value:$fallback;}
 /** A publisher can retain accessible filled brand controls across template changes. */
 public static function prefersWhiteBrandInk(array $design,array $profile=[]):bool{
  return ($design['template']??null)==='nepal-hd'||($profile['white_brand_ink']??false)===true;
 }
 /** Preserve a brand colour where possible; darken only until white text has AA contrast. */
 public static function whiteInkBackground(string $hex):string{
  $hex=self::color($hex,'#b4232b');
  $rgb=array_map(fn($i)=>hexdec(substr($hex,$i,2)),[1,3,5]);
  while(self::ink($hex)!=='#ffffff'){
   $rgb=array_map(fn($v)=>(int)floor($v*.95),$rgb);
   $hex=sprintf('#%02x%02x%02x',...$rgb);
  }
  return $hex;
 }
 public static function ink(string $hex):string{
  $hex=self::color($hex,'#142539');$rgb=[];
  foreach([1,3,5] as $i){$v=hexdec(substr($hex,$i,2))/255;$rgb[]=$v<=.04045?$v/12.92:pow(($v+.055)/1.055,2.4);}
  return .2126*$rgb[0]+.7152*$rgb[1]+.0722*$rgb[2]>.179?'#000000':'#ffffff';
 }
}
