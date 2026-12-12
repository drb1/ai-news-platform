<?php
namespace App\Services;

use App\Billing\Entitlements;
use App\Editorial\CategoryArchiveBudget;
use App\Models\{Article,Category,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
use RuntimeException;

/** Explicit operator-driven runner; never automatically applies or retries paid requests. */
final class CategoryArchiveRunner{
 private function site():Website{
  $s=app(CurrentSite::class)->get();
  if(config('remote.mode')||!$s->active||$s->remote_server_id)throw new RuntimeException('Active central publisher required.');
  return $s;
 }
 private function row(string $id,bool $lock=false):object{
  $q=DB::table('category_archive_runs')->where('website_id',$this->site()->id)->where('id',$id);
  $r=($lock?$q->lockForUpdate():$q)->first();
  if(!$r)throw new RuntimeException('Unknown archive run.');
  return $r;
 }
 private function update(string $id,array $data):void{
  DB::table('category_archive_runs')->where('website_id',$this->site()->id)->where('id',$id)->update($data+['updated_at'=>now()]);
 }
 public function create(array $slugs,array $sources,int $limit,int $budget,int $inputRate,int $outputRate,int $after,bool $publishedOnly=false,?string $secondaryOf=null):array{
  $s=$this->site();$lic=app(Entitlements::class)->requireAi('categorise');
  if($lic->ai_mode!=='gateway'||$budget<1||$budget>1000000000||$limit<1||$limit>10||$after<0)throw new RuntimeException('Invalid migration policy.');
  CategoryArchiveBudget::reserve(1,12000,$inputRate,$outputRate);
  $service=app(HistoricalCategoryClassification::class);
  $secondaryIds=null;$parentPolicy=null;
  if($secondaryOf!==null){
   if(!Str::isUuid($secondaryOf)||$slugs||$sources||$after!==0||$publishedOnly)throw new RuntimeException('Secondary run inherits taxonomy and source categories; omit allow, source, after and published-only.');
   $parent=$this->row($secondaryOf);
   $parentPolicy=json_decode($parent->policy,true,512,JSON_THROW_ON_ERROR);
   if($parent->status!=='complete'||$parent->pending_group||isset($parentPolicy['secondary_of']))throw new RuntimeException('Completed primary archive required.');
   if(DB::table('category_classification_groups')->where('website_id',$s->id)->whereIn('status',['review','started','uncertain'])->exists())throw new RuntimeException('Apply or reconcile all primary classification groups first.');
   $slugs=$parentPolicy['allow'];$sources=$parentPolicy['source'];
   $secondaryIds=$service->secondaryCandidates($sources,(int)$parentPolicy['last_id']);
   if(!$secondaryIds)throw new RuntimeException('No eligible secondary articles.');
  }
  $service->prepare($slugs,1,$after,$sources,$parentPolicy['last_id']??null,$publishedOnly,$secondaryIds);
  $model=(string)app(GlobalAi::class)->value('openai_model');
  if($model==='')throw new RuntimeException('Model required.');
  $last=$parentPolicy?(int)$parentPolicy['last_id']:(int)Article::whereNotNull('legacy_id')->max('id');
  $id=(string)Str::uuid();
  $policy=['allow'=>$slugs,'source'=>$sources,'limit'=>$limit,'budget_microusd'=>$budget,'input_rate'=>$inputRate,'output_rate'=>$outputRate,'model'=>$model,'last_id'=>$last,'published_only'=>$publishedOnly];
  if($secondaryOf!==null)$policy+=['secondary_of'=>$secondaryOf,'secondary_ids'=>$secondaryIds];
  DB::transaction(function()use($s,$id,$policy,$after){
   Website::lockForUpdate()->findOrFail($s->id);
   if(DB::table('category_archive_runs')->where('website_id',$s->id)->whereIn('status',['ready','paused','blocked','budget'])->exists())throw new RuntimeException('An unfinished archive run already exists.');
   if(isset($policy['secondary_of'])){
    foreach(DB::table('category_archive_runs')->where('website_id',$s->id)->cursor() as $prior){
     $old=json_decode($prior->policy,true,512,JSON_THROW_ON_ERROR);
     if(($old['secondary_of']??null)===$policy['secondary_of'])throw new RuntimeException('Secondary run already created for this archive; inspect existing history.');
    }
   }
   DB::table('category_archive_runs')->insert(['id'=>$id,'website_id'=>$s->id,'status'=>'ready','policy'=>json_encode($policy,JSON_THROW_ON_ERROR),'cursor'=>$after,'created_at'=>now(),'updated_at'=>now()]);
  });
  return $this->status($id);
 }
 public function status(string $id):array{
  $r=$this->row($id);$p=json_decode($r->policy,true,512,JSON_THROW_ON_ERROR);
  if(isset($p['secondary_ids'])){$p['secondary_candidates']=count($p['secondary_ids']);unset($p['secondary_ids']);}
  return ['run'=>$id,'status'=>$r->status,'cursor'=>(int)$r->cursor,'processed'=>(int)$r->processed,'reserved_microusd'=>(int)$r->reserved_microusd,'pending_group'=>$r->pending_group,'policy'=>$p];
 }
 public function control(string $id,string $action):array{
  DB::transaction(function()use($id,$action){
   $r=$this->row($id,true);
   if($action==='pause'&&$r->status==='ready')$this->update($id,['status'=>'paused']);
   elseif($action==='resume'&&$r->status==='paused'&&!$r->pending_group)$this->update($id,['status'=>'ready']);
   elseif($action==='close'&&in_array($r->status,['ready','paused','budget','blocked'],true)&&!$r->pending_group)$this->update($id,['status'=>'closed']);
   else throw new RuntimeException('Run cannot perform requested transition.');
  });
  return $this->status($id);
 }
 public function run(string $id,int $groups):array{
  $s=$this->site();
  if($groups<1||$groups>10)throw new RuntimeException('Groups per invocation must be 1–10.');
  $lock=Cache::lock('category-archive-run:'.$s->id,1800);
  if(!$lock->get())throw new RuntimeException('Archive runner already active.');
  try{
   $service=app(HistoricalCategoryClassification::class);
   for($i=0;$i<$groups;$i++){
    $r=$this->row($id);if($r->status!=='ready'||$r->pending_group)break;
    $p=json_decode($r->policy,true,512,JSON_THROW_ON_ERROR);
    if(app(GlobalAi::class)->value('openai_model')!==$p['model'])throw new RuntimeException('Configured model changed.');
    $g=$service->prepare($p['allow'],$p['limit'],(int)$r->cursor,$p['source'],(int)$p['last_id'],(bool)($p['published_only']??false),$p['secondary_ids']??null);
    if(!$g['count']){$this->update($id,['status'=>'complete']);break;}
    $remaining=$this->gatewayRemaining();
    if($remaining<$g['count'])break;
    $bytes=strlen(json_encode($g['request'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $reserve=CategoryArchiveBudget::reserve($bytes,12000,$p['input_rate'],$p['output_rate']);
    $gid=(string)Str::uuid();
    $ok=DB::transaction(function()use($id,$r,$p,$reserve,$gid){
     $fresh=$this->row($id,true);
     if($fresh->status!=='ready'||$fresh->pending_group||(int)$fresh->cursor!==(int)$r->cursor)return false;
     if((int)$fresh->reserved_microusd+$reserve>$p['budget_microusd']){$this->update($id,['status'=>'budget']);return false;}
     $this->update($id,['pending_group'=>$gid,'pending_reserve_microusd'=>$reserve,'reserved_microusd'=>(int)$fresh->reserved_microusd+$reserve]);
     return true;
    });
    if(!$ok)break;
    try{
     $result=$service->classify($p['allow'],$p['limit'],(int)$r->cursor,$p['source'],$g['input_bytes'],$gid,(int)$p['last_id'],$g['states'],(bool)($p['published_only']??false),$p['secondary_ids']??null);
     if(($result['group']??null)!==$gid||($result['count']??0)!==$g['count'])throw new RuntimeException('Unexpected group result.');
     $this->settle($id,$gid);
    }catch(\Throwable){
     $this->update($id,['status'=>'blocked']);
     break;
    }
   }
   return $this->status($id);
  }finally{$lock->release();}
 }
 private function gatewayRemaining():int{
  $s=$this->site();$org=$s->organisation_id;
  $policy=DB::table('publisher_ai_policies')->where('organisation_id',$org)->first();
  if(!$policy)return 0;
  $q=DB::table('global_ai_requests')->where('organisation_id',$org)->where('historical_batch',false);
  return max(0,min((int)$policy->daily_units-(int)(clone $q)->where('created_at','>=',now()->startOfDay())->sum('units'),(int)$policy->monthly_units-(int)(clone $q)->where('created_at','>=',now()->startOfMonth())->sum('units')));
 }
 private function settle(string $id,string $gid):void{
  DB::transaction(function()use($id,$gid){
   $r=$this->row($id,true);if($r->pending_group!==$gid)throw new RuntimeException('Pending group mismatch.');
   $g=app(HistoricalCategoryClassification::class)->inspect($gid);
   if($g['status']!=='review')throw new RuntimeException('Group is not ready for review.');
   $states=$g['snapshot']['states'];$p=json_decode($r->policy,true,512,JSON_THROW_ON_ERROR);
   $usage=$g['usage'];if(!is_int($usage['input_tokens']??null)||!is_int($usage['output_tokens']??null))throw new RuntimeException('Missing usage.');
   $actual=CategoryArchiveBudget::actual($usage['input_tokens'],$usage['output_tokens'],$p['input_rate'],$p['output_rate']);
   $total=(int)$r->reserved_microusd-(int)$r->pending_reserve_microusd+$actual;
   $status=$total>=$p['budget_microusd']?'budget':($r->status==='paused'?'paused':'ready');
   $this->update($id,['pending_group'=>null,'pending_reserve_microusd'=>0,'reserved_microusd'=>$total,'cursor'=>max(array_column($states,'id')),'processed'=>(int)$r->processed+count($states),'status'=>$status]);
  });
 }
 /** Explicit recovery after a terminated worker. Keep all uncertain provider costs and history. */
 public function recoverInterrupted(string $id,string $expectedGroup,bool $execute):array{
  $s=$this->site();
  if(!Str::isUuid($expectedGroup))throw new RuntimeException('Confirm the interrupted group UUID.');
  $runLock=Cache::lock('category-archive-run:'.$s->id,1800);
  if(!$runLock->get())throw new RuntimeException('Archive runner lock is active; wait for expiry and verify the worker has stopped.');
  try{
   $groupLock=Cache::lock('category-classification:'.$s->id,300);
   if(!$groupLock->get())throw new RuntimeException('Classification lock is active.');
   try{
    return DB::transaction(function()use($s,$id,$expectedGroup,$execute){
     Website::lockForUpdate()->findOrFail($s->id);
     $r=$this->row($id,true);
     if(!in_array($r->status,['ready','blocked','paused'],true)||$r->pending_group!==$expectedGroup)throw new RuntimeException('Pending group or run state changed.');
     $g=DB::table('category_classification_groups')->where('website_id',$s->id)->where('id',$expectedGroup)->lockForUpdate()->first();
     if($g&&(!in_array($g->status,['started','uncertain'],true)||$g->results!==null||$g->usage!==null))throw new RuntimeException('Group has results or is not interrupted; use normal reconciliation.');
     $ledger=DB::table('global_ai_requests')->where('organisation_id',$s->organisation_id)->where('request_id',$expectedGroup)->lockForUpdate()->first();
     if($ledger&&(!$g||$ledger->kind!=='categorise'||!in_array($ledger->status,['started','failed','generated'],true)))throw new RuntimeException('Unexpected gateway identity or state.');
     if($ledger&&((int)$ledger->reserved_minor!==0||(bool)$ledger->prepaid_debit))throw new RuntimeException('Monetary debit requires separate billing review; recovery stopped.');
     // Require old reservations, even if a process lock was lost during deployment.
     if(\Illuminate\Support\Carbon::parse($r->updated_at)->gt(now()->subMinutes(5))||($g&&\Illuminate\Support\Carbon::parse($g->updated_at)->gt(now()->subMinutes(5)))||($ledger&&\Illuminate\Support\Carbon::parse($ledger->updated_at)->gt(now()->subMinutes(5))))throw new RuntimeException('Reservation is too recent for interrupted recovery.');
     $policy=json_decode($r->policy,true,512,JSON_THROW_ON_ERROR);
     if(app(GlobalAi::class)->value('openai_model')!==$policy['model'])throw new RuntimeException('Archive model changed.');
     $prepared=app(HistoricalCategoryClassification::class)->prepare($policy['allow'],$policy['limit'],(int)$r->cursor,$policy['source'],(int)$policy['last_id'],(bool)($policy['published_only']??false),$policy['secondary_ids']??null);
     if($g){
      $snapshot=json_decode($g->snapshot,true,512,JSON_THROW_ON_ERROR);
      if(($prepared['states']??[])!==$snapshot['states']||($prepared['categories']??[])!==$snapshot['categories']||!empty($snapshot['secondary'])!==isset($policy['secondary_ids']))throw new RuntimeException('Article or taxonomy snapshot changed; manual review required.');
     }
     $retained=$ledger?(int)$r->pending_reserve_microusd:0;
     $total=(int)$r->reserved_microusd-(int)$r->pending_reserve_microusd+$retained;
     if($execute){
      if($g)DB::table('category_classification_groups')->where('website_id',$s->id)->where('id',$expectedGroup)->update(['status'=>'retry_authorised','updated_at'=>now()]);
      // Do not rewrite the gateway outcome, debit, tokens or request identity.
      $this->update($id,['status'=>'paused','pending_group'=>null,'pending_reserve_microusd'=>0,'reserved_microusd'=>$total]);
     }
     return ['run'=>$id,'status'=>$execute?'paused':$r->status,'mode'=>$execute?'recovered':'preview','group'=>$expectedGroup,'gateway_status'=>$ledger->status??null,'processed'=>(int)$r->processed,'cursor'=>(int)$r->cursor,'retry_articles'=>$prepared['count']??0,'retained_uncertain_microusd'=>$retained,'reserved_microusd'=>$total,'provider_charge_uncertain'=>$ledger!==null,'pending_group'=>$execute?null:$expectedGroup];
    });
   }finally{$groupLock->release();}
  }finally{$runLock->release();}
 }
 public function reconcile(string $id):array{
  $r=$this->row($id);
  if(!$r->pending_group)throw new RuntimeException('No pending group.');
  $this->settle($id,$r->pending_group);
  return $this->status($id);
 }
}
