<?php
namespace App\Jobs;
use App\Models\{Article,AiUsage,Website};
use App\Tenancy\CurrentSite;
use App\Billing\{Entitlements,Credits};
use App\Services\NewsAi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\{DB,Cache,Storage,Log};
final class GenerateNewsAi implements ShouldQueue{
 use Queueable;
 public int $tries=1;
 public int $timeout=150;
 public bool $failOnTimeout=true;
 public bool $replaceLegacy=false;
 public bool $automatic=false;
 public function __construct(public int $siteId,public int $usageId,bool $replaceLegacy=false,bool $automatic=false){$this->replaceLegacy=$replaceLegacy;$this->automatic=$automatic;}
 public function handle():void{
  $site=Website::whereNull('remote_server_id')->where('active',true)->findOrFail($this->siteId);
  app(CurrentSite::class)->run($site,function(){
   $usage=AiUsage::findOrFail($this->usageId);
   if($usage->status!=='queued')return;
   $lock=Cache::lock('lnn-ai:'.$this->siteId.':'.$usage->article_id.':'.$usage->kind,200);
   // A duplicate delivery must not mark an in-flight paid request as failed.
   if(!$lock->get())return;
   $start=microtime(true);$payload=null;
   try{
    $usage->refresh();if($usage->status!=='queued')return;
    $a=Article::findOrFail($usage->article_id);
    if($usage->kind==='translation'&&$this->queue==='news-ai-auto'&&($a->status!=='published'||!$a->published_at||$a->published_at->isFuture())){$usage->update(['status'=>'skipped','error_code'=>'automatic_translation_waits_for_publication']);return;}
    $lic=app(Entitlements::class)->requireAi($usage->kind);
    if($lic->ai_mode!==$usage->billing_mode||$a->sourceHash()!==$usage->source_hash)throw new \RuntimeException('stale_source_or_licence');
    if($a->is_demo&&(!\App\Editorial\DemoNews::allowed()||!config('lnn.demo_ai_enabled')))throw new \RuntimeException('demo_disabled');
    $existing=$a->outputs()->where(['kind'=>$usage->kind,'source_hash'=>$usage->source_hash])->first();
    $upgrade=$this->replaceLegacy&&$usage->kind==='translation'&&$existing&&!isset($existing->payload['body_html']);
    $replaceAudio=$this->replaceLegacy&&$existing&&\App\Editorial\Narration::isAudio($usage->kind);
    $replaceEditor=$this->replaceLegacy&&$usage->kind==='editor'&&$existing&&!isset($existing->payload['edited_body_html']);
    if($existing&&!$upgrade&&!$replaceAudio&&!$replaceEditor){$usage->update(['status'=>'skipped']);return;}
    if($usage->kind==='translation'&&!\App\Editorial\StagingTranslationBudget::reserve((int)$a->id)){$usage->update(['status'=>'failed','error_code'=>'staging_translation_limit']);return;}
    if(!AiUsage::whereKey($usage->id)->where('status','queued')->update(['status'=>'started']))return;
    $usage->refresh();
    if(\App\Editorial\AiGeneration::dailyTokens()>=\App\Editorial\AiLimits::forSite(Website::findOrFail($this->siteId))['daily_tokens']){$usage->update(['status'=>'failed','error_code'=>'daily_token_threshold']);return;}
    if($lic->ai_mode==='prepaid')app(Credits::class)->reserve($lic->organisation_id,$usage->kind,'usage:'.$usage->id);
    $payload=app(NewsAi::class)->generate($a,$usage->kind,$lic,$usage);
    DB::transaction(function()use($a,$usage,$payload,$upgrade,$replaceAudio,$replaceEditor){$fresh=Article::lockForUpdate()->findOrFail($a->id);$active=AiUsage::lockForUpdate()->findOrFail($usage->id);if($active->status!=='started')throw new \RuntimeException('Job no longer active.');if($fresh->sourceHash()!==$usage->source_hash)throw new \RuntimeException('stale_source');if(\App\Editorial\Narration::isAudio($usage->kind)&&!\App\Editorial\Narration::matches($fresh,$usage->kind,$payload))throw new \RuntimeException('stale_narration');if($replaceAudio||$replaceEditor){$old=$fresh->outputs()->where(['kind'=>$usage->kind,'source_hash'=>$usage->source_hash])->lockForUpdate()->firstOrFail();$old->update(['payload'=>$payload,'approved_at'=>null]);}elseif($upgrade){$old=$fresh->outputs()->where(['kind'=>'translation','source_hash'=>$usage->source_hash])->lockForUpdate()->firstOrFail();if(isset($old->payload['body_html']))throw new \RuntimeException('Translation already upgraded.');if($old->approved_at)$old->update(['pending_payload'=>$payload]);else $old->update(['payload'=>$payload,'approved_at'=>null]);}else{$fresh->outputs()->create(['kind'=>$usage->kind,'source_hash'=>$usage->source_hash,'payload'=>$payload,'auto_approval_pending'=>$this->automatic&&in_array($usage->kind,['summary','translation'],true)]);}$usage->update(['status'=>'generated']);});
    if($usage->kind==='embedding'){try{app(\App\Services\VectorIndex::class)->put($a,$payload['vector']);}catch(\Throwable $e){Log::warning('Vector sync failed',['website_id'=>$this->siteId]);}}
   }catch(\Throwable $e){
    if(in_array($usage->kind,['audio','audio_en','thumbnail'],true)&&isset($payload['path'])&&\App\Editorial\MediaObjects::owned($payload['path']))\App\Editorial\MediaObjects::delete($payload['path']);
    $safeGatewayDenial=$usage->billing_mode==='gateway'&&$e instanceof \Symfony\Component\HttpKernel\Exception\HttpException&&$e->getStatusCode()===429&&in_array($e->getMessage(),['Global AI allowance exhausted.','Monthly gateway spending limit reached.'],true);
    if($safeGatewayDenial){$usage->update(['status'=>'failed','error_code'=>'gateway_allowance_exhausted']);return;}
    $code=$e instanceof \Illuminate\Http\Client\RequestException?'provider_http_'.$e->response->status():($e instanceof \Illuminate\Http\Client\ConnectionException?'provider_timeout_or_connection':(in_array($e->getMessage(),['provider_response_incomplete','invalid_summary_output','missing_translation_or_text','translation_layout_mismatch','stale_narration','narration_too_long','narration_edition_unavailable','editor_output_too_long'],true)?$e->getMessage():'generation_failed'));
    $usage->update(['status'=>'failed','error_code'=>$code]);Log::warning('News AI job failed',['website_id'=>$this->siteId,'usage_id'=>$usage->id,'code'=>$code]);
   }finally{$usage->update(['duration_ms'=>(int)((microtime(true)-$start)*1000)]);$lock->release();}
  });
 }
 public function failed(?\Throwable $e):void{
  $site=Website::find($this->siteId);if($site)app(CurrentSite::class)->run($site,fn()=>AiUsage::whereKey($this->usageId)->whereIn('status',['queued','started'])->update(['status'=>'failed','error_code'=>'worker_failed']));
 }
}