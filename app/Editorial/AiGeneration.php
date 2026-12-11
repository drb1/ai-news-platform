<?php
namespace App\Editorial;
use App\Models\{Article,AiUsage,Website};
use App\Billing\Entitlements;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Bus};
use Illuminate\Validation\ValidationException;
final class AiGeneration{
 // A running job has a 150-second timeout and 240-second queue retry window.
 // Never retry automatically: a request might already have been billed.
 public static function effectiveStatus(AiUsage $usage):string{
  if($usage->status==='started'&&$usage->updated_at->lte(now()->subMinutes(5)))return 'failed';
  if($usage->status==='queued'&&$usage->updated_at->lte(now()->subMinutes(30)))return 'failed';
  return $usage->status;
 }
 public static function dailyTokens():int{
  return (int)AiUsage::where('historical_batch',false)->where('created_at','>=',now()->startOfDay())->sum(DB::raw('COALESCE(batch_reserved_tokens,COALESCE(input_tokens,0)+COALESCE(output_tokens,0))'));
 }
 public static function expire():int{
  return AiUsage::where(function($q){$q->where(fn($b)=>$b->where('status','started')->where('updated_at','<=',now()->subMinutes(5)))->orWhere(fn($b)=>$b->where('status','queued')->where('updated_at','<=',now()->subMinutes(30)));})->update(['status'=>'failed','error_code'=>'stale_job']);
 }
 public function enqueue(Article $article,string $kind,bool $replaceLegacy=false,bool $automatic=false):string{
  if($article->is_demo&&(!DemoNews::allowed()||!config('lnn.demo_ai_enabled')))throw ValidationException::withMessages(['ai'=>'Demo AI is disabled.']);
  $lic=app(Entitlements::class)->requireAi($kind);
  $site=app(CurrentSite::class)->id();
  if($lic->ai_mode==='byok'&&!Narration::isAudio($kind)&&!in_array($kind,['duplicate','embedding'],true)&&!\App\Models\PublisherAiCredential::where('organisation_id',$lic->organisation_id)->first()?->openai_key)throw ValidationException::withMessages(['ai'=>'Configure your publisher OpenAI key before generating text.']);
  if($lic->ai_mode==='platform'&&!app(\App\Services\GlobalAi::class)->value('openai_key')&&!Narration::isAudio($kind))throw ValidationException::withMessages(['ai'=>'Configure OPENAI_API_KEY before generating text.']);
  return DB::transaction(function()use($article,$kind,$lic,$site,$replaceLegacy,$automatic){
   $freshSite=Website::lockForUpdate()->findOrFail($site);$limits=AiLimits::forSite($freshSite);
   $a=Article::lockForUpdate()->findOrFail($article->id);$hash=$a->sourceHash();
   if($automatic&&$kind==='translation'&&($a->status!=='published'||!$a->published_at||$a->published_at->isFuture()))return 'Automatic translation waits for publication.';
   if($kind==='translation'&&!empty($a->legacy_data['migration_issues'])&&empty($a->legacy_data['migration_reviewed_at']))throw ValidationException::withMessages(['ai'=>'Resolve the legacy migration review before translating this article.']);
   if(Narration::isAudio($kind)){if(!Narration::available($a,Narration::english($kind)))throw ValidationException::withMessages(['ai'=>'Approve the current translation before generating this narration.']);[$title,$body]=Narration::text($a,Narration::english($kind));if(mb_strlen($title.$body)>8000)throw ValidationException::withMessages(['ai'=>'Narration supports up to 8,000 characters per edition.']);}
   $existing=$a->outputs()->where(['kind'=>$kind,'source_hash'=>$hash])->first();
   $replaceLegacy=$replaceLegacy&&$existing&&(Narration::isAudio($kind)||($kind==='translation'&&!isset($existing->payload['body_html'])&&!$existing->pending_payload)||($kind==='editor'&&!isset($existing->payload['edited_body_html'])&&(($a->body_format??'plain')!=='plain'||!empty($a->inline_media))));
   if($existing&&!$replaceLegacy)return 'Already generated. Review the existing result.';
   // Expire abandoned jobs without automatically retrying a potentially billed request.
   self::expire();
   if(AiUsage::where(['article_id'=>$a->id,'kind'=>$kind,'source_hash'=>$hash])->whereIn('status',array_merge(['queued','started'],\App\Services\HistoricalTranslationBatch::ACTIVE))->exists())return 'Generation already queued or processing.';
   if($automatic&&$kind==='translation'&&AiUsage::where('kind','translation')->whereIn('status',['queued','started'])->exists())return 'Automatic translation waiting for active work.';
   if($kind==='thumbnail'&&AiLimits::attemptsToday()->where('kind','thumbnail')->count()>=$limits['daily_thumbnails'])throw ValidationException::withMessages(['ai'=>'Daily thumbnail attempt limit reached.']);
   if($lic->ai_mode==='gateway'&&($reason=app(\App\Services\GlobalAi::class)->allowanceError($freshSite,$kind))!==null){
    if($automatic)return $reason;
    throw ValidationException::withMessages(['ai'=>$reason]);
   }
   $daily=AiLimits::attemptsToday()->count();
   if($kind==='translation'&&AiLimits::attemptsToday()->where('kind','translation')->count()>=$limits['translation_daily_limit'])throw ValidationException::withMessages(['ai'=>'Daily translation attempt limit reached.']);
   if($daily>=$limits['daily_attempts'])throw ValidationException::withMessages(['ai'=>'Daily editorial AI attempt limit reached.']);
   if(self::dailyTokens()>=$limits['daily_tokens'])throw ValidationException::withMessages(['ai'=>'Daily recorded AI token limit reached.']);
   if($kind==='translation'&&!StagingTranslationBudget::reserve((int)$a->id))throw ValidationException::withMessages(['ai'=>'Staging translation limit reached (80 distinct articles). Full archive translation is available only in production.']);
   $usage=AiUsage::create(['article_id'=>$a->id,'kind'=>$kind,'source_hash'=>$hash,'status'=>'queued','input_chars'=>mb_strlen($a->title.$a->body),'billing_mode'=>$lic->ai_mode]);
   Bus::dispatch((new \App\Jobs\GenerateNewsAi($site,$usage->id,$replaceLegacy,$automatic))->onConnection('database')->onQueue($automatic&&$kind==='translation'?'news-ai-auto':'news-ai'));
   return 'AI generation queued. The result will appear in AI Studio when the worker completes; review before approval.';
  });
 }
}