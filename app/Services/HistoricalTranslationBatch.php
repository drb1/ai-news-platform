<?php
namespace App\Services;
use App\Billing\Entitlements;
use App\Editorial\{AiGeneration,BatchTranslationCodec,StagingTranslationBudget,HistoricalBatchLimits,AiAutomation,HistoricalBatchErrors};
use App\Models\{Article,AiUsage,Website,User,PublisherAiCredential};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Cache,Http};
use Illuminate\Support\Str;
use RuntimeException;

/** Operator-only paid batch workflow. Never resubmit an uncertain provider request. */
final class HistoricalTranslationBatch{
 public const ACTIVE=['batch_reserved','batch_submitting','batch_pending'];
 private const API='https://api.openai.com/v1';
 private const TERMINAL=['completed','failed','expired','cancelled'];
 private function credentials():array{
  $lic=app(Entitlements::class)->requireAi('translation');
  if(!in_array($lic->ai_mode,['byok','platform','gateway'],true))throw new RuntimeException('Historical batch requires an authorised AI licence.');
  $global=app(GlobalAi::class);
  if($lic->ai_mode==='gateway'&&!$global->value('enabled'))throw new RuntimeException('Global AI is disabled.');
  $key=$lic->ai_mode==='byok'?PublisherAiCredential::where('organisation_id',$lic->organisation_id)->first()?->openai_key:$global->value('openai_key');
  $model=(string)$global->value('openai_model');
  if(!is_string($key)||$key===''||($model===''||strlen($model)>100))throw new RuntimeException('AI credentials or model unavailable.');
  return [$key,$model,$lic->ai_mode];
 }
 private function http(string $key){return Http::withToken($key)->acceptJson()->withOptions(['allow_redirects'=>false])->connectTimeout(10)->timeout(120);}
 private function validId(mixed $id,string $type):string{
  if(!is_string($id)||!preg_match($type==='batch'?'/^batch_[A-Za-z0-9_-]{1,90}$/D':'/^file[-_][A-Za-z0-9_-]{1,90}$/D',$id))throw new RuntimeException('Invalid provider identifier.');
  return $id;
 }
 private function scope(Website $site,User $owner,callable $fn):mixed{
  if(config('remote.mode')||!$site->active||$site->remote_server_id||!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new RuntimeException('Active central publisher and exact owner required.');
  return app(CurrentSite::class)->run($site,function()use($site,$fn){
   $lock=Cache::lock('historical-translation-batch:'.$site->id,900);
   if(!$lock->get())throw new RuntimeException('Batch operation already running.');
   try{return $fn();}finally{$lock->release();}
  });
 }
 public function submit(Website $site,User $owner,int $limit,int $after,bool $execute):array{
  if($limit<1||$limit>100||$after<0)throw new RuntimeException('Invalid batch limit (1–100) or cursor.');
  if($execute&&StagingTranslationBudget::restricted())throw new RuntimeException('Historical bulk submission requires production deployment.');
  return $this->scope($site,$owner,function()use($site,$limit,$after,$execute){
   [$key,$model,$mode]=$this->credentials();$group=(string)Str::uuid();$lines=[];
   $report=DB::transaction(function()use($site,$limit,$after,$execute,$model,$mode,$key,$group,&$lines){
    $fresh=Website::lockForUpdate()->findOrFail($site->id);
    if(!$fresh->active||$fresh->remote_server_id)throw new RuntimeException('Publisher changed.');
    $limits=HistoricalBatchLimits::forSite($fresh);
    if($execute)$limit=min($limit,$limits['batch_size']);
    if($execute&&!$limits['enabled'])throw new RuntimeException('Enable historical processing in Platform Admin.');
    if($execute&&AiUsage::whereIn('status',['batch_reserved','batch_submitting'])->exists())throw new RuntimeException('Resolve the uncertain historical submission first.');
    if($execute&&AiUsage::where('status','batch_pending')->distinct()->count('batch_group')>=10)throw new RuntimeException('Ten historical groups already pending.');
    $attempts=$translations=max(0,$limits['daily_translations']-HistoricalBatchLimits::attemptsToday());
    $tokens=max(0,$limits['daily_tokens']-HistoricalBatchLimits::tokensToday());
    $q=Article::whereNotNull('legacy_id')->where('is_demo',false)->where('status','published')->where('published_at','<=',now())->whereRaw("LOWER(COALESCE(body, '')) NOT LIKE ?",['%lorem ipsum%'])
     ->whereDoesntHave('outputs',fn($b)=>$b->where('kind','translation')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))
     ->whereNotExists(fn($b)=>$b->selectRaw('1')->from('ai_usages')->whereColumn('ai_usages.website_id','articles.website_id')->whereColumn('ai_usages.article_id','articles.id')->whereColumn('ai_usages.source_hash','articles.current_source_hash')->where('ai_usages.kind','translation')->where(fn($u)=>$u->whereNull('ai_usages.error_code')->orWhere('ai_usages.error_code','!=',HistoricalBatchErrors::RETRYABLE)->orWhereNull('ai_usages.model')->orWhere('ai_usages.model',$model)));
    // A legacy numeric cursor is only a filter, not a publication-order cursor.
    if($after>0)$q->where('id','<',$after);
    $q->whereNotNull('body')->where('body','!=','');
    if(!AiAutomation::enabled($fresh,'translation_en'))$q->where('source_language','en');
    if(!AiAutomation::enabled($fresh,'translation_ne'))$q->where('source_language','ne');
    $out=['mode'=>$execute?'execute':'dry-run','group'=>$execute?$group:null,'model'=>$model,'examined'=>0,'selected'=>0,'reserved_tokens'=>0,'next_after'=>$after,'legacy_ids'=>[],'articles'=>[]];
    foreach($q->orderByDesc('published_at')->orderByDesc('id')->limit(min(1000,$limit*10))->lockForUpdate()->get() as $a){
     if($out['selected']>=min($attempts,$translations,$limit))break;
     $legacy=$a->legacy_data??[];
     if(($legacy['source']??null)!=='wordpress'||empty($legacy['source_fingerprint'])||(!empty($legacy['migration_issues'])&&empty($legacy['migration_reviewed_at']))||trim($a->title)===''){
      $out['examined']++;$out['next_after']=$a->id;continue;
     }
     $codec=app(BatchTranslationCodec::class);
     try{$body=$codec->request($a,$model,(int)app(GlobalAi::class)->value('max_output_tokens'),true);}catch(RuntimeException){$out['examined']++;$out['next_after']=$a->id;continue;}
     $encoded=json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
     // UTF-8 bytes plus framing headroom and maximum output: conservative budgeting, not a provider token quote.
     $reserve=strlen($encoded)+1024+$body['max_output_tokens'];
     if($reserve>500000){$out['examined']++;$out['next_after']=$a->id;continue;}
     if($out['reserved_tokens']+$reserve>$tokens)break;
     if($execute&&!StagingTranslationBudget::reserve((int)$a->id))break;
     if($execute){
      $usage=new AiUsage(['article_id'=>$a->id,'kind'=>'translation','source_hash'=>$a->sourceHash(),'status'=>'batch_reserved','input_chars'=>mb_strlen($a->title.$a->body),'billing_mode'=>$mode,'model'=>$model]);
      $usage->forceFill(['historical_batch'=>true,'batch_group'=>$group,'batch_key_digest'=>hash('sha256',$key),'batch_revision'=>$a->revision,'batch_reserved_tokens'=>$reserve])->save();
      $lines[]=json_encode(['custom_id'=>'usage-'.$usage->id,'method'=>'POST','url'=>'/v1/responses','body'=>$body],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
     }
     $out['examined']++;$out['selected']++;$out['reserved_tokens']+=$reserve;$out['next_after']=$a->id;$out['legacy_ids'][]=$a->legacy_id;$out['articles'][]=['id'=>$a->id,'published_at'=>$a->published_at->toIso8601String()];
    }
    if($execute&&$mode==='gateway'&&$out['selected'])app(HistoricalGatewayReservation::class)->reserve($fresh,$group,$out['selected']);
    return $out;
   });
   if(!$execute||!$lines)return $report;
   // Persist the reservation before any network calls. An interrupted upload cannot submit a paid batch.
   $file=$this->validId($this->http($key)->attach('file',implode("\n",$lines)."\n",'translation-'.$group.'.jsonl')->post(self::API.'/files',['purpose'=>'batch'])->throw()->json('id'),'file');
   AiUsage::where('batch_group',$group)->where('status','batch_reserved')->update(['provider_input_file_id'=>$file,'status'=>'batch_submitting']);
   // Do not retry POST /batches after a timeout. Reconcile the provider ID using metadata.
   $batch=$this->http($key)->post(self::API.'/batches',['input_file_id'=>$file,'endpoint'=>'/v1/responses','completion_window'=>'24h','metadata'=>['archive_group'=>$group,'website_id'=>(string)$site->id]])->throw()->json();
   $id=$this->validId($batch['id']??null,'batch');
   AiUsage::where('batch_group',$group)->where('status','batch_submitting')->update(['provider_batch_id'=>$id,'status'=>'batch_pending']);
   return $report+['provider_batch_id'=>$id,'provider_status'=>$batch['status']??null];
  });
 }
 public function status(Website $site,User $owner,?string $group=null):array{
  return $this->scope($site,$owner,function()use($group){
   $q=AiUsage::whereNotNull('batch_group');if($group!==null){if(!Str::isUuid($group))throw new RuntimeException('Invalid batch group.');$q->where('batch_group',$group);}
   return $q->selectRaw('batch_group, provider_batch_id, status, count(*) as total')->groupBy('batch_group','provider_batch_id','status')->orderByDesc('batch_group')->limit(300)->get()->toArray();
  });
 }
 public function collect(Website $site,User $owner,string $group,?string $attach=null):array{
  if(!Str::isUuid($group))throw new RuntimeException('Invalid batch group.');
  return $this->scope($site,$owner,function()use($site,$group,$attach){
   [$key,,$mode]=$this->credentials();
   $rows=AiUsage::where('batch_group',$group)->get();
   if($rows->isEmpty()||$rows->count()>100)throw new RuntimeException('Unknown or invalid batch group.');
   $active=$rows->filter(fn($r)=>in_array($r->status,self::ACTIVE,true));
   if($active->isEmpty()){if($mode==='gateway')app(HistoricalGatewayReservation::class)->settle($site,$group);return ['group'=>$group,'status'=>'already_reconciled'];}
   $first=$active->first();$file=$this->validId($first->provider_input_file_id,'file');
   $id=$this->validId($first->provider_batch_id??$attach,'batch');
   if($attach!==null&&$attach!==$id)throw new RuntimeException('Provider ID conflicts with recorded batch.');
   foreach($active as $r)if(!hash_equals((string)$r->batch_key_digest,hash('sha256',$key))||$r->billing_mode!==$mode||$r->provider_input_file_id!==$file||($r->provider_batch_id!==null&&$r->provider_batch_id!==$id))throw new RuntimeException('Batch credential or identity changed; reconcile with original project credentials.');
   $batch=$this->http($key)->get(self::API.'/batches/'.$id)->throw()->json();
   if(($batch['id']??null)!==$id||($batch['input_file_id']??null)!==$file||($batch['endpoint']??null)!=='/v1/responses'||($batch['metadata']['archive_group']??null)!==$group||($batch['metadata']['website_id']??null)!==(string)$site->id)throw new RuntimeException('Provider batch identity mismatch.');
   AiUsage::where('batch_group',$group)->whereIn('status',self::ACTIVE)->update(['provider_batch_id'=>$id,'status'=>'batch_pending']);
   $status=$batch['status']??'unknown';
   if(!in_array($status,self::TERMINAL,true))return ['group'=>$group,'provider_batch_id'=>$id,'status'=>$status];
   $expected=$rows->keyBy(fn($r)=>'usage-'.$r->id);$results=[];
   foreach(['output_file_id','error_file_id'] as $field){
    if(empty($batch[$field]))continue;
    $output=$this->validId($batch[$field],'file');
    $bytes=$this->http($key)->get(self::API.'/files/'.$output.'/content')->throw()->body();
    if(strlen($bytes)>64*1024*1024)throw new RuntimeException('Batch result exceeds local bound.');
    foreach(explode("\n",$bytes) as $line){
     if(trim($line)==='')continue;
     $record=json_decode($line,true,512,JSON_THROW_ON_ERROR);$custom=$record['custom_id']??null;
     if(!is_string($custom)||!$expected->has($custom)||isset($results[$custom]))throw new RuntimeException('Unexpected or duplicate batch result identifier.');
     $results[$custom]=$record;
    }
    unset($bytes);
   }
   $wholeRejected=HistoricalBatchErrors::allRejected($batch);
   $counts=['group'=>$group,'provider_batch_id'=>$id,'status'=>$status,'generated'=>0,'failed'=>0,'skipped'=>0];
   foreach($active as $row){
    $result=DB::transaction(function()use($site,$row,$results,$wholeRejected){
     Website::lockForUpdate()->findOrFail($site->id);
     $u=AiUsage::lockForUpdate()->findOrFail($row->id);
     if($u->status!=='batch_pending')return 'skipped';
     $a=Article::lockForUpdate()->findOrFail($u->article_id);
     $record=$results['usage-'.$u->id]??[];$body=$record['response']['body']??null;
     if(is_array($body)&&is_int($body['usage']['input_tokens']??null)&&is_int($body['usage']['output_tokens']??null)&&$body['usage']['input_tokens']>=0&&$body['usage']['output_tokens']>=0){
      $u->forceFill(['input_tokens'=>$body['usage']['input_tokens'],'output_tokens'=>$body['usage']['output_tokens'],'batch_reserved_tokens'=>null]);
     }
     if($a->status!=='published'||!$a->published_at||$a->published_at->isFuture()||$a->is_demo||$a->sourceHash()!==$u->source_hash||(int)$a->revision!==(int)$u->batch_revision||(!empty($a->legacy_data['migration_issues'])&&empty($a->legacy_data['migration_reviewed_at']))||$a->outputs()->where('kind','translation')->where('source_hash',$u->source_hash)->exists()){
      $u->forceFill(['status'=>'skipped','error_code'=>'stale_or_existing_translation'])->save();return 'skipped';
     }
     if(($record['response']['status_code']??null)!==200||!is_array($body)||!empty($record['error'])){
      $code=$wholeRejected?HistoricalBatchErrors::RETRYABLE:HistoricalBatchErrors::code($record);
      if($code===HistoricalBatchErrors::RETRYABLE&&(!$u->historical_batch||!$this->canRecoverWithoutDoubleCharge($site,$u->batch_group,$u->billing_mode)))$code='batch_model_rejected_billing_review';
      $u->forceFill(['status'=>'failed','error_code'=>$code])->save();return 'failed';
     }
     try{
      $payload=app(BatchTranslationCodec::class)->decode($a,$body,(bool)$u->historical_batch);
     }catch(\Throwable $e){
      $u->forceFill(['status'=>'failed','error_code'=>HistoricalBatchErrors::validation($e)])->save();return 'failed';
     }
     $sourcePoints=$payload['source_summary_points']??null;unset($payload['source_summary_points']);
     $a->outputs()->create(['kind'=>'translation','source_hash'=>$u->source_hash,'payload'=>$payload,'approved_at'=>null,'auto_approval_pending'=>(bool)$u->historical_batch]);
     if($u->historical_batch&&\App\Editorial\ShortSummary::valid($sourcePoints)&&AiAutomation::enabled(Website::findOrFail($site->id),'summary')&&!$a->outputs()->where('kind','summary')->where('source_hash',$u->source_hash)->exists()&&!AiUsage::where('article_id',$a->id)->where('kind','summary')->where('source_hash',$u->source_hash)->whereIn('status',['queued','started','generated'])->exists()){
      $a->outputs()->create(['kind'=>'summary','source_hash'=>$u->source_hash,'payload'=>['points'=>$sourcePoints],'approved_at'=>null,'auto_approval_pending'=>true]);
     }
     $u->forceFill(['status'=>'generated','error_code'=>null])->save();return 'generated';
    });
    $counts[$result]++;
   }
   if($mode==='gateway')app(HistoricalGatewayReservation::class)->settle($site,$group);
   $this->suspendIfNeeded($site,$group);
   return $counts;
  });
 }
 private function canRecoverWithoutDoubleCharge(Website $site,string $group,string $mode):bool{
  if($mode!=='gateway')return in_array($mode,['byok','platform'],true);
  $ledger=DB::table('global_ai_requests')->where('organisation_id',$site->organisation_id)->where('request_id',$group)->where('historical_batch',true)->first();
  return $ledger&&(int)$ledger->reserved_minor===0&&!(bool)$ledger->prepaid_debit;
 }
 private function suspendIfNeeded(Website $site,string $group):void{
  $q=AiUsage::where('batch_group',$group)->where('historical_batch',true);
  $total=(clone $q)->count();$failed=(clone $q)->where('status','failed')->count();
  $rejected=(clone $q)->whereIn('error_code',[HistoricalBatchErrors::RETRYABLE,'batch_model_rejected_billing_review'])->exists();
  if(!HistoricalBatchErrors::shouldPause($failed,$total,$rejected))return;
  DB::transaction(function()use($site,$group,$total,$failed,$rejected){
   $fresh=Website::lockForUpdate()->findOrFail($site->id);
   $v=$fresh->editorial_ai_limits??[];
   $v['historical_enabled']=false;
   $v['historical_pause_reason']=$rejected?'Provider model rejected; verify replacement before resuming.':"Batch $group: $failed/$total failed; review before resuming.";
   $fresh->forceFill(['editorial_ai_limits'=>$v])->save();
  });
 }
 /** Reconcile previously generic failures from original provider evidence, never issue a new paid request here. */
 public function recoverRejected(Website $site,User $owner,string $group,bool $execute=false):array{
  if(!Str::isUuid($group))throw new RuntimeException('Invalid batch group.');
  return $this->scope($site,$owner,function()use($site,$group,$execute){
   [$key,$model,$mode]=$this->credentials();
   $fresh=Website::findOrFail($site->id);
   if(HistoricalBatchLimits::forSite($fresh)['enabled'])throw new RuntimeException('Pause historical processing before reconciliation.');
   $rows=AiUsage::where('batch_group',$group)->where('historical_batch',true)->get();
   if($rows->isEmpty()||$rows->count()>100||$rows->contains(fn($r)=>in_array($r->status,self::ACTIVE,true)))throw new RuntimeException('A terminal historical group is required.');
   $first=$rows->first();$id=$this->validId($first->provider_batch_id,'batch');$file=$this->validId($first->provider_input_file_id,'file');
   foreach($rows as $r)if(!hash_equals((string)$r->batch_key_digest,hash('sha256',$key))||$r->billing_mode!==$mode||$r->provider_batch_id!==$id||$r->provider_input_file_id!==$file)throw new RuntimeException('Provider credentials or group identity changed.');
   $batch=$this->http($key)->get(self::API.'/batches/'.$id)->throw()->json();
   if(($batch['id']??null)!==$id||($batch['input_file_id']??null)!==$file||($batch['endpoint']??null)!=='/v1/responses'||($batch['metadata']['archive_group']??null)!==$group||($batch['metadata']['website_id']??null)!==(string)$site->id||!in_array($batch['status']??null,self::TERMINAL,true))throw new RuntimeException('Provider identity or terminal status mismatch.');
   $expected=$rows->keyBy(fn($r)=>'usage-'.$r->id);$records=[];
   foreach(['output_file_id','error_file_id'] as $field){
    if(empty($batch[$field]))continue;
    $out=$this->validId($batch[$field],'file');$bytes=$this->http($key)->get(self::API.'/files/'.$out.'/content')->throw()->body();
    if(strlen($bytes)>64*1024*1024)throw new RuntimeException('Batch result exceeds local bound.');
    foreach(explode("\n",$bytes) as $line){
     if(!trim($line))continue;
     $r=json_decode($line,true,512,JSON_THROW_ON_ERROR);$custom=$r['custom_id']??null;
     if(!is_string($custom)||!$expected->has($custom)||isset($records[$custom]))throw new RuntimeException('Unexpected or duplicate provider record.');
     $records[$custom]=$r;
    }
   }
   $whole=HistoricalBatchErrors::allRejected($batch);
   $eligible=[];$other=0;$preserved=0;$billing=0;
   foreach($rows as $r){
    if($r->status==='generated'){$preserved++;continue;}
    if($r->status!=='failed'||$r->error_code!=='batch_invalid_or_missing_result'||$r->input_tokens!==null||$r->output_tokens!==null||$r->model===$model){$other++;continue;}
    if(!$whole&&HistoricalBatchErrors::code($records['usage-'.$r->id]??[])!==HistoricalBatchErrors::RETRYABLE){$other++;continue;}
    if(!$this->canRecoverWithoutDoubleCharge($site,$group,$mode)){$billing++;continue;}
    $eligible[]=$r->id;
   }
   if($execute&&$eligible)DB::transaction(function()use($site,$group,$eligible,$mode){
    $fresh=Website::lockForUpdate()->findOrFail($site->id);
    if(HistoricalBatchLimits::forSite($fresh)['enabled']||!$this->canRecoverWithoutDoubleCharge($site,$group,$mode))throw new RuntimeException('Recovery policy changed.');
    AiUsage::where('batch_group',$group)->whereIn('id',$eligible)->where('status','failed')->where('error_code','batch_invalid_or_missing_result')->whereNull('input_tokens')->whereNull('output_tokens')->update(['error_code'=>HistoricalBatchErrors::RETRYABLE,'batch_reserved_tokens'=>null]);
   });
   return ['group'=>$group,'mode'=>$execute?'recover':'preview','replacement_model'=>$model,'recoverable'=>count($eligible),'preserved_successful'=>$preserved,'other_or_uncertain'=>$other,'billing_review_required'=>$billing];
  });
 }
 /** A reserved group never reached the paid create call; release it only explicitly. */
 public function abandonReserved(Website $site,User $owner,string $group):array{
  if(!Str::isUuid($group))throw new RuntimeException('Invalid batch group.');
  return $this->scope($site,$owner,function()use($group){
   $q=AiUsage::where('batch_group',$group);
   if(!(clone $q)->exists()||(clone $q)->where('status','!=','batch_reserved')->exists()||(clone $q)->whereNotNull('provider_input_file_id')->exists())throw new RuntimeException('Only pre-submission reservations can be abandoned.');
   return ['abandoned'=>$q->update(['status'=>'failed','error_code'=>'batch_reservation_abandoned'])];
  });
 }
}
