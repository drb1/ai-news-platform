<?php
namespace App\Editorial;
use App\Models\{Article,AiUsage};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Cache,Log};
final class AutomaticTranslation{
 public function run():int{
  $site=app(CurrentSite::class)->get();
  if(!config('lnn.translate_imports',true)&&!$site->auto_translation)return 0;
  $lock=Cache::lock('auto-translation:'.$site->id,30);if(!$lock->get())return 0;
  try{
   if(AiUsage::where('kind','translation')->whereIn('status',['queued','started'])->exists())return 0;
   if(AiUsage::where('kind','translation')->where('created_at','>=',now()->startOfDay())->count()>=$site->translation_daily_limit)return 0;
   // Imported drafts are deliberately eligible: importing and approving translations are separate operations.
   $eligible=Article::where('is_demo',false)->whereDoesntHave('outputs',fn($q)=>$q->where('kind','translation')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ai_usages')->whereColumn('ai_usages.website_id','articles.website_id')->whereColumn('ai_usages.article_id','articles.id')->whereColumn('ai_usages.source_hash','articles.current_source_hash')->where('ai_usages.kind','translation'));
   if(($allocated=StagingTranslationBudget::allocatedWhenFull())!==null)$eligible->whereIn('articles.id',$allocated);
   $a=null;
   if(config('lnn.translate_imports',true))$a=(clone $eligible)->where('import_translation',true)->whereIn('status',['draft','review','scheduled','published'])->oldest('id')->first();
   if(!$a&&$site->auto_translation)$a=(clone $eligible)->whereIn('status',['review','scheduled','published'])->latest('updated_at')->first();
   if(!$a)return 0;$result=app(AiGeneration::class)->enqueue($a,'translation',false,true);return str_starts_with($result,'AI generation queued.')?1:0;
  }catch(\Throwable $e){Log::warning('Automatic translation not queued',['website_id'=>$site->id,'exception'=>get_class($e)]);return 0;}finally{$lock->release();}
 }
}
