<?php
namespace App\Editorial;
use App\Models\{Article,AiUsage};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Cache,Log};
final class AutomaticTranslation{
 public function run():int{
  $site=app(CurrentSite::class)->get();
  $explicit=$site->ai_automation!==null;
  $english=$explicit?AiAutomation::enabled($site,'translation_en'):true;
  $nepali=$explicit?AiAutomation::enabled($site,'translation_ne'):true;
  if(($explicit&&!$english&&!$nepali)||(!$explicit&&!config('lnn.translate_imports',true)&&!$site->auto_translation))return 0;
  $lock=Cache::lock('auto-translation:'.$site->id,30);if(!$lock->get())return 0;
  try{
   if(AiUsage::where('kind','translation')->whereIn('status',['queued','started'])->exists())return 0;
   if(AiLimits::attemptsToday()->where('kind','translation')->count()>=AiLimits::forSite($site)['translation_daily_limit'])return 0;
   // Only published source revisions are eligible for automatic translation.
   $eligible=Article::where('is_demo',false)->where('status','published')->where('published_at','<=',now())->whereDoesntHave('outputs',fn($q)=>$q->where('kind','translation')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ai_usages')->whereColumn('ai_usages.website_id','articles.website_id')->whereColumn('ai_usages.article_id','articles.id')->whereColumn('ai_usages.source_hash','articles.current_source_hash')->where('ai_usages.kind','translation')->where(fn($b)=>$b->whereNull('ai_usages.error_code')->orWhereNotIn('ai_usages.error_code',['automatic_translation_waits_for_publication','gateway_allowance_exhausted'])));
   if(!$english)$eligible->where('source_language','en');
   if(!$nepali)$eligible->where('source_language','ne');
   $eligible->whereRaw("LOWER(COALESCE(body, '')) NOT LIKE ?",['%lorem ipsum%']);
   if(($allocated=StagingTranslationBudget::allocatedWhenFull())!==null)$eligible->whereIn('articles.id',$allocated);
   if(array_key_exists('historical_enabled',$site->editorial_ai_limits??[]))$eligible->whereNull('legacy_id');
   $a=null;
   if(!$explicit&&config('lnn.translate_imports',true))$a=(clone $eligible)->where('import_translation',true)->latest('published_at')->orderByDesc('id')->first();
   if(!$a&&($explicit||$site->auto_translation)){
    $ready=fn($a)=>trim(ArticleText::plain($a->body??'',$a->body_format??'plain'))!==''&&(empty($a->legacy_data['migration_issues'])||!empty($a->legacy_data['migration_reviewed_at']));
    $a=(clone $eligible)->whereNull('legacy_id')->whereIn('status',['draft','review','scheduled','published'])->latest('published_at')->orderByDesc('id')->limit(30)->get()->first($ready);
    if(!$a)$a=(clone $eligible)->latest('published_at')->orderByDesc('id')->limit(30)->get()->first($ready);
   }
   if(!$a)return 0;$result=app(AiGeneration::class)->enqueue($a,'translation',false,true);return str_starts_with($result,'AI generation queued.')?1:0;
  }catch(\Throwable $e){Log::warning('Automatic translation not queued',['website_id'=>$site->id,'exception'=>get_class($e)]);return 0;}finally{$lock->release();}
 }
}
