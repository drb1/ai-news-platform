<?php
namespace App\Editorial;
use App\Models\{Article,AiUsage};
use App\Tenancy\CurrentSite;
use App\Billing\Entitlements;
use App\Services\NewsAi;
use Illuminate\Support\Facades\{Cache,DB,Log};
final class AutomaticTranslation{
 public function run():int{
  $site=app(CurrentSite::class)->get();if(!$site->auto_translation)return 0;
  try{$lic=app(Entitlements::class)->requireAi('translation');}catch(\Throwable){return 0;}
  $lock=Cache::lock('auto-translation:'.$site->id,150);if(!$lock->get())return 0;
  try{
   if(AiUsage::where('kind','translation')->where('created_at','>=',now()->startOfDay())->count()>=$site->translation_daily_limit)return 0;
   $article=Article::where('is_demo',false)->whereIn('status',['review','scheduled','published'])
    ->whereDoesntHave('outputs',fn($q)=>$q->where('kind','translation')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))
    ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ai_usages')->whereColumn('ai_usages.website_id','articles.website_id')->whereColumn('ai_usages.article_id','articles.id')->whereColumn('ai_usages.source_hash','articles.current_source_hash')->where('ai_usages.kind','translation'))
    ->latest('updated_at')->first();if(!$article)return 0;
   $hash=$article->sourceHash();$articleLock=Cache::lock('lnn-ai:'.$site->id.':'.$article->id.':translation',150);if(!$articleLock->get())return 0;
   try{
    if($article->outputs()->where(['kind'=>'translation','source_hash'=>$hash])->exists())return 0;
    $usage=AiUsage::create(['article_id'=>$article->id,'kind'=>'translation','source_hash'=>$hash,'status'=>'started','input_chars'=>mb_strlen($article->title.$article->body),'billing_mode'=>$lic->ai_mode]);
    if($lic->ai_mode==='prepaid')app(\App\Billing\Credits::class)->reserve($lic->organisation_id,'translation','usage:'.$usage->id);
    $payload=app(NewsAi::class)->generate($article,'translation',$lic);
    DB::transaction(function()use($article,$hash,$payload){$fresh=Article::lockForUpdate()->findOrFail($article->id);if($fresh->sourceHash()!==$hash)throw new \RuntimeException('Source changed');$fresh->outputs()->create(['kind'=>'translation','source_hash'=>$hash,'payload'=>$payload]);});
    $usage->update(['status'=>'generated']);return 1;
   }catch(\Throwable $e){if(isset($usage))$usage->update(['status'=>'failed']);Log::warning('Automatic translation failed',['website_id'=>$site->id,'article_id'=>$article->id,'exception'=>get_class($e)]);return 0;}finally{$articleLock->release();}
  }finally{$lock->release();}
 }
}