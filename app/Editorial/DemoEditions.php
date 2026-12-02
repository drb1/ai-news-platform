<?php
namespace App\Editorial;
use App\Models\Article;
final class DemoEditions{
 public function fill():int{
  abort_unless(DemoNews::allowed(),403);
  $topics=['uk'=>['Community cooperation in Britain','Nepali community connections in London','Preserving language and identity abroad'],'nepal'=>['Development and public services in Nepal','Changing urban life in Kathmandu','Citizen participation in local development'],'business'=>['Nepali entrepreneurship in Britain','Digital tools for small businesses','Nepali products and diaspora markets'],'sports'=>['Nepali cricket and young players','Community connections through sport','Training and talent development','Youth participation in local sport'],'culture'=>['The diversity of Nepali arts and culture','Traditional festivals abroad','Folk music for younger generations','Traditional Nepali dance','Cultural community gatherings','Language and literature abroad'],'interviews'=>['Community and the future','Enterprise and society','Education and culture','Diaspora experiences','Art and identity','Tourism and culture'],'shorts'=>['A glimpse of London','Life in the diaspora','A Himalayan village','The Nepali community'],'travel'=>['Himalayan village life and tourism','Cultural destinations in Nepal','Sustainable tourism and communities','Culture in hill settlements']];
  $angles=['Analysis','Community perspective','Young voices','Opportunities and challenges','Editorial introduction','Cultural context','Future debate','Local perspectives','Discussion','Shared experiences'];$count=0;
  foreach(Article::where('is_demo',true)->with('category')->lazyById(100) as $a){
   $group=str_replace('demo-','',$a->category->slug);$titles=$topics[$group]??['Sample news'];$n=max(0,(int)substr($a->slug,strrpos($a->slug,'-')+1)-1);$title=$titles[$n%count($titles)];if($n>=count($titles))$title.=' — '.$angles[intdiv($n-count($titles),count($titles))%count($angles)];
   $body="This is fictional demonstration content for testing the website. It makes no claim about a real event or individual.\n\n".$title." is a sample editorial topic used to test bilingual headlines, formatting and mobile layouts.\n\nThis image is an AI-generated illustration, not documentary evidence. Real publication requires verified facts and licensed imagery.";
   foreach(['translation'=>['title'=>'Demo: '.$title,'body'=>$body,'summary_points'=>['Fictional demonstration article.','Topic: '.$title.'.','Illustrative image, not documentary evidence.']],'summary'=>['points'=>['यो वेबसाइट परीक्षणका लागि काल्पनिक नमुना लेख हो।','विषय: '.$a->title.'।','तस्बिर उदाहरण मात्र हो।']]] as $kind=>$payload){
    $output=$a->outputs()->firstOrCreate(['kind'=>$kind,'source_hash'=>$a->sourceHash()],['payload'=>$payload,'approved_at'=>now()]);if($output->wasRecentlyCreated)$count++;
   }
   if(empty($a->inline_media)&&$a->image_path){$asset=\App\Models\MediaAsset::where('path',$a->image_path)->first();if($asset)$a->update(['inline_media'=>[['asset_id'=>$asset->id,'after'=>2,'caption'=>'नमुना तस्बिर','caption_en'=>'Demo illustration']]]);}
  }return $count;
 }
}