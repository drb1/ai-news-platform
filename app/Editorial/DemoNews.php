<?php
namespace App\Editorial;
use App\Models\{Article,Category,MediaAsset,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Support\Facades\{DB,Storage};
final class DemoNews {
 public static function allowed():bool{
  return app()->environment('local')&&in_array(app(CurrentSite::class)->get()->domain,['127.0.0.1','localhost','::1'],true);
 }
 public function seed(Website $site,bool $layout):int{
  return app(CurrentSite::class)->run($site,function()use($site,$layout){
   if(!self::allowed())throw new \RuntimeException('Demo seeding is restricted to a local loopback publisher.');
   $owner=$site->members()->wherePivot('role','owner')->first();
   if(!$owner)throw new \RuntimeException('Create a publisher owner with lnn:create-editor before seeding.');
   $groups=[
    ['uk','बेलायत','UK','community','feature',[
     'बेलायतमा नेपाली समुदायको साझा पहल र नयाँ पुस्ताको भूमिका','लन्डनमा नेपाली समुदायबीच सहकार्यका सम्भावना','प्रवासमा भाषा र पहिचान जोगाउने प्रयास']],
    ['nepal','नेपाल','Nepal','nepal','spotlight',[
     'नेपालको विकास र सार्वजनिक सेवाबारे एक चर्चा','काठमाडौंको बदलिँदो सहरी जीवन','स्थानीय विकासमा नागरिक सहभागिताको महत्व']],
    ['business','अर्थ तथा व्यापार','Business','business','grid',[
     'बेलायतमा नेपाली उद्यमशीलताका अवसर','साना व्यवसायका लागि डिजिटल प्रविधिको भूमिका','नेपाली उत्पादन र प्रवासी बजारको सम्बन्ध']],
    ['sports','खेलकुद','Sport','sports','wide',[
     'नेपाली क्रिकेट र युवा खेलाडीको भविष्य','समुदायमा खेलकुदले जोड्ने सम्बन्ध','खेल प्रशिक्षण र प्रतिभा विकासका सम्भावना','स्थानीय खेलकुद र युवा सहभागिता']],
    ['culture','कला तथा संस्कृति','Culture','culture','grid',[
     'नेपाली कला र संस्कृतिको विविधता','प्रवासमा परम्परागत पर्वको महत्व','नयाँ पुस्तासम्म लोकसंगीत पुर्‍याउने पहल','नेपाली परम्परागत नृत्यको परिचय','सामुदायिक मेलाको सांस्कृतिक महत्व','भाषा र साहित्यको प्रवासी यात्रा']],
    ['interviews','विशेष अन्तर्वार्ता','Interviews','interview','video',[
     'विशेष संवाद: प्रवासी समुदाय र भविष्य','कार्यक्रम नमुना: उद्यम र समाज','विशेष कुराकानी: शिक्षा र संस्कृतिको सम्बन्ध','प्रवासी जीवन: अनुभव र नयाँ पुस्ता','सामुदायिक संवाद: कला र पहिचान','कार्यक्रम नमुना: पर्यटन र संस्कृति']],
    ['shorts','सर्टस्','Shorts','reporter','shorts',[
     'लन्डनको एक झलक','प्रवासी जीवनको छोटो परिचय','हिमाली गाउँको एक झलक','नेपाली समुदायको छोटो झलक']],
    ['travel','पर्यटन','Travel','mountains','grid4',[
     'हिमाली गाउँको जीवन र पर्यटन','नेपालका सांस्कृतिक गन्तव्यको परिचय','दिगो पर्यटन र स्थानीय समुदाय','पहाडी बस्तीको सांस्कृतिक परिचय']],
   ];
   return DB::transaction(function()use($site,$owner,$groups,$layout){
    Website::lockForUpdate()->findOrFail($site->id);
    $images=[];$categories=[];$sections=[];$count=0;
    foreach(['community','nepal','business','sports','culture','interview','reporter','mountains'] as $image){
     $path='sites/'.$site->id.'/demo-fixtures/'.$image.'.webp';$source=database_path('demo-images/'.$image.'.webp');
     if(!is_file($source)||!Storage::disk('local')->put($path,file_get_contents($source)))throw new \RuntimeException('Missing demo image: '.$image);
     MediaAsset::firstOrCreate(['path'=>$path],['name'=>'DEMO — '.$image,'user_id'=>$owner->id,'alt_text'=>'AI-generated illustrative demo image','credit'=>'AI-generated demo illustration; not a real news photograph']);
     $images[$image]=$path;
    }
    foreach($groups as $index=>[$slug,$ne,$en,$image,$format,$titles]){
     $category=Category::firstOrCreate(['slug'=>'demo-'.$slug],['name_ne'=>$ne,'name_en'=>$en]);
     $categories[]=$category->id;$sections[]=['category_id'=>$category->id,'layout'=>$format,'title'=>$ne];
     // 4 categories × 13 + 4 categories × 12 = 100 stable demo fixtures.
     $target=$index<4?13:12;
     $angles=['विशेष विश्लेषण','समुदायको दृष्टिकोण','नयाँ पुस्ताको अनुभव','सम्भावना र चुनौती','सम्पादकीय परिचय','सांस्कृतिक सन्दर्भ','भविष्यको बहस','स्थानीय दृष्टिकोण','विषयगत चर्चा','साझा अनुभव'];
     $original=$titles;
     while(count($titles)<$target){$n=count($titles)-count($original);$titles[]=$original[$n%count($original)].' — '.$angles[intdiv($n,count($original))%count($angles)];}
     foreach($titles as $n=>$title){
      $article=Article::where('slug','demo-'.$slug.'-'.($n+1))->first();
      if($article){if(!$article->is_demo)throw new \RuntimeException('Demo slug conflicts with real content.');continue;}
      $asset=match(true){$slug==='shorts'&&$n===2=>'mountains',$slug==='interviews'&&$n===1=>'business',$slug==='interviews'&&$n===2=>'community',$slug==='interviews'&&$n===3=>'reporter',$slug==='interviews'&&$n===4=>'culture',$slug==='interviews'&&$n===5=>'mountains',default=>$image};
      $body="यो वेबसाइट परीक्षणका लागि तयार गरिएको काल्पनिक नमुना लेख हो। यसमा वास्तविक घटना वा व्यक्तिबारे समाचार दाबी गरिएको छैन।\n\n".$title." भन्ने विषयमा समाचार, विश्लेषण र सम्पादकीय सामग्री प्रस्तुत गर्दा पाठकलाई स्पष्ट र उपयोगी जानकारी दिन सकिन्छ। यो अनुच्छेद समाचारको लम्बाइ, नेपाली अक्षर, तस्बिर र मोबाइल दृश्य परीक्षण गर्न राखिएको हो।\n\nयस लेखमा प्रयोग गरिएको तस्बिर कृत्रिम बुद्धिमत्ताद्वारा सिर्जना गरिएको उदाहरण मात्र हो। वास्तविक प्रकाशन अघि सत्यापित तथ्य, स्रोत र अनुमति प्राप्त तस्बिर प्रयोग गर्नुपर्छ।";
      $a=Article::create(['slug'=>'demo-'.$slug.'-'.($n+1),'category_id'=>$category->id,'user_id'=>$owner->id,'title'=>'नमुना: '.$title,'body'=>$body,'body_format'=>'plain','status'=>'published','published_at'=>now()->subMinutes($index*15+$n+1),'image_path'=>$images[$asset],'image_credit'=>'AI-generated demo illustration; not documentary evidence','featured'=>$index<3&&$n===0,'revision'=>1]);
      $a->forceFill(['is_demo'=>true,'demo_media_type'=>in_array($format,['video','shorts'],true)?$format:null])->save();
      $count++;
     }
    }
    $engine=app(Design::class);$record=WebsiteDesign::lockForUpdate()->first();
    if(!$record||$layout){
     $order=[5,4,0,1,2,3,7,6];
     $ordered=array_map(fn($i)=>$sections[$i],$order);
     $ordered[2]['title']='प्रवासी आवाज · बेलायत';
     $slots=array_values(array_filter(Design::SLOTS,fn($slot)=>!str_ends_with($slot,'_extra')||in_array($slot,['home_after_1_extra','home_after_3_extra','home_after_5_extra'],true)));
     $settings=array_replace($engine->defaults(),$record?->published??[],['template'=>'lead','menu_mode'=>'custom','menu'=>$categories,'sections'=>$ordered,'slots'=>$slots]);
     if($engine->founder())$settings['accent']='#de1c3e';
     if(!$record)WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);
     else $record->update(['draft'=>$settings,'published'=>$settings,'revision'=>$record->revision+1,'published_at'=>now()]);
    }
    app(DemoEditions::class)->fill();
    return $count;
   },3);
  });
 }
 public function archive(Website $site):int{
  return app(CurrentSite::class)->run($site,function(){
   if(!self::allowed())throw new \RuntimeException('Local demo only.');
   return Article::where('is_demo',true)->where('status','!=','archived')->update(['status'=>'archived','scheduled_at'=>null,'published_at'=>null,'revision'=>DB::raw('revision + 1')]);
  });
 }
}
