<?php
namespace App\Themes;
use App\Models\{WebsiteDesign,Category,MediaAsset};
use App\Tenancy\CurrentSite;
class Design {
 const TEMPLATES=['lead'=>'Media-led magazine','classic'=>'Classic newspaper','compact'=>'Compact grid'];
 const LAYOUTS=['grid'=>'News grid','feature'=>'Featured + list','video'=>'Video programmes','shorts'=>'Vertical shorts','spotlight'=>'Spotlight with side stories','wide'=>'Full-width feature + cards','grid4'=>'Four-column news grid','rows'=>'Alternating editorial rows'];
 const SLOTS=['home_top','home_between','home_bottom','article_top','article_bottom','home_after_1','home_after_2','home_after_3','home_after_4','home_after_5','home_after_6','home_after_7','home_after_8','home_after_1_extra','home_after_2_extra','home_after_3_extra','home_after_4_extra','home_after_5_extra','home_after_6_extra','home_after_7_extra','home_after_8_extra'];
 const CATEGORY_SLOTS=['category_top','category_middle','category_bottom_1','category_bottom_2','category_bottom_3'];
 const READER_SLOTS=['home_before_video','home_after_video','article_inline_1','article_inline_2'];
 const SQUARE_SLOTS=['spotlight_left','spotlight_right'];
 public static function allSlots():array{return array_merge(self::SLOTS,self::CATEGORY_SLOTS,self::SQUARE_SLOTS,self::READER_SLOTS);}
 public static function adSize(string $slot):string{return in_array($slot,self::SQUARE_SLOTS,true)?'300 × 300 px':'1200 × 120 px';}
 public function founder():bool{return app(CurrentSite::class)->get()->organisation->slug==='london-nepal-news';}
 public function defaults():array{
  $s=app(CurrentSite::class)->get();
  return ['template'=>'lead','name'=>$s->name,'tagline'=>$s->tagline??'','accent'=>$this->founder()?'#de1c3e':'#b4232b','header'=>$this->founder()?'#21418e':'#142539','logo_id'=>null,'logo_shape'=>'original','logo_trim'=>0,'menu_mode'=>'all','menu'=>[],'sections'=>[],'slots'=>['home_top','article_bottom'],'footer'=>'','show_date'=>true,'hero_youtube_id'=>null,'category_slots'=>self::CATEGORY_SLOTS,'square_slots'=>self::SQUARE_SLOTS,'reader_slots'=>self::READER_SLOTS];
 }
 public function record():?WebsiteDesign{return WebsiteDesign::first();}
 public function current():array{
  $request=request();if(!$request->attributes->has('design.current'))$request->attributes->set('design.current',array_replace($this->defaults(),$request->attributes->get('design.preview')??$this->record()?->published??[]));
  $d=$request->attributes->get('design.current');
  if($this->founder()){if(in_array(strtolower($d['accent']),['#b4232b','#de1d3e'],true))$d['accent']='#de1c3e';if(strtolower($d['header'])==='#142539')$d['header']='#21418e';}
  return $d;
 }
 public function preview():bool{return request()->attributes->has('design.preview');}
 public function menu(array $d){
  $cats=request()->attributes->get('public.menu.categories');
  if($cats===null){$cats=Category::when(!\App\Editorial\DemoNews::allowed(),fn($q)=>$q->where('slug','not like','demo-%'))->orderBy('id')->get()->keyBy('id');request()->attributes->set('public.menu.categories',$cats);}
  return $d['menu_mode']==='all'?$cats:collect($d['menu'])->map(fn($id)=>$cats->get((int)$id))->filter();
 }
 public function logo(array $d):?MediaAsset{return !empty($d['logo_id'])?MediaAsset::find($d['logo_id']):null;}
 public static function color($value,string $fallback):string{return is_string($value)&&preg_match('/^#[0-9a-f]{6}$/iD',$value)?$value:$fallback;}
 public static function ink(string $hex):string{
  $hex=self::color($hex,'#142539');$rgb=[];
  foreach([1,3,5] as $i){$v=hexdec(substr($hex,$i,2))/255;$rgb[]=$v<=.04045?$v/12.92:pow(($v+.055)/1.055,2.4);}
  return .2126*$rgb[0]+.7152*$rgb[1]+.0722*$rgb[2]>.179?'#000000':'#ffffff';
 }
}