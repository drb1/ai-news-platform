<?php
namespace App\Editorial;
use App\Models\{Article,AiUsage,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Cache,Log};
final class AiAutomation{
 public const LABELS=[
  'translation_en'=>'English translation','translation_ne'=>'Nepali translation',
  'summary'=>'Short summary (original language)','categorise'=>'Category suggestions',
  'editor'=>'Editorial assistant','seo'=>'SEO suggestions','audio'=>'Nepali narration',
  'audio_en'=>'English narration','thumbnail'=>'Missing thumbnail illustration',
  'duplicate'=>'Duplicate detection','factcheck'=>'Fact-checking checklist','social'=>'Social captions',
  'embedding'=>'Semantic search index','moderation'=>'Comment screening'
 ];
 public static function enabled(Website $site,string $kind):bool{
  $settings=$site->ai_automation??[];
  if(array_key_exists($kind,$settings))return (bool)$settings[$kind];
  return match($kind){'translation_en','translation_ne'=>(bool)$site->auto_translation||config('lnn.translate_imports',true),'moderation'=>true,default=>false};
 }
 public function run():int{
  $site=app(CurrentSite::class)->get();$lock=Cache::lock('news-auto-ai:'.$site->id,50);
  if(!$lock->get())return 0;
  try{
   // At most one new article task per tick, rotating kinds to avoid starvation.
   if(AiUsage::where('kind','!=','translation')->whereIn('status',['queued','started'])->where('created_at','>=',now()->subMinutes(30))->exists())return 0;
   $kinds=array_values(array_filter(array_keys(self::LABELS),fn($k)=>!in_array($k,['translation_en','translation_ne','moderation'],true)&&self::enabled($site,$k)));
   if(!$kinds)return 0;
   $offset=(int)Cache::get('news-auto-ai-offset:'.$site->id,0)%count($kinds);
   for($i=0;$i<count($kinds);$i++){
    $kind=$kinds[($offset+$i)%count($kinds)];
    try{
     $q=Article::where('is_demo',false)->where(fn($b)=>$b->where('status','published')->orWhere(fn($d)=>$d->whereNull('legacy_id')->whereIn('status',['draft','review','scheduled'])))
      ->whereRaw("LOWER(COALESCE(body, '')) NOT LIKE ?",['%lorem ipsum%'])
      ->whereDoesntHave('outputs',fn($b)=>$b->where('kind',$kind)->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))
      ->whereNotExists(fn($b)=>$b->selectRaw('1')->from('ai_usages')->whereColumn('ai_usages.website_id','articles.website_id')->whereColumn('ai_usages.article_id','articles.id')->whereColumn('ai_usages.source_hash','articles.current_source_hash')->where('ai_usages.kind',$kind)->where(fn($b)=>$b->whereNull('ai_usages.error_code')->orWhere('ai_usages.error_code','!=','gateway_allowance_exhausted')));
     if(array_key_exists('historical_enabled',$site->editorial_ai_limits??[]))$q->whereNull('legacy_id');
     if($kind==='thumbnail')$q->whereNull('image_path');
     foreach($q->orderByRaw('CASE WHEN legacy_id IS NULL THEN 0 ELSE 1 END')->orderByRaw('CASE WHEN legacy_id IS NULL THEN id ELSE 0 END DESC')->orderByRaw('CASE WHEN published_at IS NULL THEN 1 ELSE 0 END')->orderByDesc('published_at')->orderByDesc('id')->limit(20)->get() as $a){
      if(trim(ArticleText::plain($a->body??'',$a->body_format??'plain'))==='')continue;
      if(!empty($a->legacy_data['migration_issues'])&&empty($a->legacy_data['migration_reviewed_at']))continue;
      if(Narration::isAudio($kind)&&!Narration::available($a,Narration::english($kind)))continue;
      $result=app(AiGeneration::class)->enqueue($a,$kind,false,true);
      if(str_starts_with($result,'AI generation queued.')){
       Cache::put('news-auto-ai-offset:'.$site->id,($offset+$i+1)%count($kinds),86400);return 1;
      }
     }
    }catch(\Throwable $e){Log::warning('Automatic AI feature not queued',['website_id'=>$site->id,'kind'=>$kind,'exception'=>get_class($e)]);}
   }
   return 0;
  }finally{$lock->release();}
 }
}
