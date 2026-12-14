<?php
namespace App\Import;
use App\Billing\Entitlements;
use App\Editorial\{ArticleText,MediaObjects,Workflow};
use App\Models\{Article,MediaAsset,User,Website,WordPressImport,WordPressTransfer,WordPressTransferItem};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;

/** Source pushes bounded articles; never connect to source network or accept database credentials. */
final class WordPressPush{
 public function locked(int $id,callable $work):mixed{
  $disk=Storage::disk('local');$dir='sites/'.app(CurrentSite::class)->id().'/imports/transfers';
  $disk->makeDirectory($dir);$lock=fopen($disk->path($dir.'/'.$id.'.lock'),'c');
  if(!$lock)throw new \RuntimeException('Transfer lock unavailable.');
  try{abort_unless(flock($lock,LOCK_EX|LOCK_NB),409,'Transfer busy; retry.');return $work();}
  finally{flock($lock,LOCK_UN);fclose($lock);}
 }
 public function authenticate(string $token):WordPressTransfer{
  abort_unless(preg_match('/^([1-9][0-9]{0,17})\.([a-f0-9]{64})$/D',$token,$m),401,'Invalid transfer token.');
  $t=WordPressTransfer::find((int)$m[1]);
  abort_unless($t&&hash_equals($t->token_hash,hash('sha256',$m[2]))&&$t->expires_at->isFuture()&&$t->status!=='revoked',401,'Invalid or expired transfer token.');
  $owner=User::find($t->user_id);
  abort_unless($owner&&!$owner->suspended_at&&!$owner->password_setup_pending&&!$owner->must_change_password&&(int)$owner->session_version===$t->session_version&&app(CurrentSite::class)->get()->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists(),403,'Transfer owner is no longer authorised.');
  app(Entitlements::class)->require('cms');return $t;
 }
 public function status(WordPressTransfer $t):array{
  return $t->only(['id','status','source_url','through','total','audit_cursor','import_cursor','audited','processed','media_bytes','ready','held','quarantined','existing','incremental_baseline']);
 }
 public function begin(WordPressTransfer $t,array $d):array{
  $url=$d['source_url']??null;$through=$d['through']??null;$total=$d['total']??null;
  abort_unless(is_string($url)&&strlen($url)<=500&&filter_var($url,FILTER_VALIDATE_URL)&&in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)&&!parse_url($url,PHP_URL_USER)&&!parse_url($url,PHP_URL_PASS)&&is_int($through)&&$through>0&&is_int($total)&&$total>0&&$total<=1000000&&$total<=$through,422,'Invalid source manifest.');
  if($t->incremental_baseline!==null){
   abort_unless(($d['incremental_protocol']??null)===1,422,'Install migration connector v1.2 or newer for incremental transfers.');
   abort_unless($t->source_url===$url&&$through>=$t->incremental_baseline,409,'Source differs from the completed transfer or its archive is behind the reviewed baseline.');
  }
  if($t->status==='created')$t->update(['source_url'=>$url,'through'=>$through,'total'=>$total,'status'=>'preflight']);
  else abort_unless($t->source_url===$url&&$t->through===$through&&$t->total===$total,409,'Source manifest changed; create a new transfer.');
  return $this->status($t);
 }
 private function space(int $bytes=0):void{
  $free=disk_free_space(Storage::disk('local')->path(''));
  abort_unless($free!==false&&$free>=(app()->environment('testing')?(int)config('lnn.test_transfer_reserve_mb',0):15360)*1048576+$bytes*3,507,'Insufficient server storage; contact platform operator.');
 }
 /** Temporary archive contains only referenced validated relative paths; no extraction. */
 private function archive(array $source,array $media,int $transfer):array{
  $allowed=[];foreach($source['articles'] as $r){if($r['image'])$allowed[$r['image']]=true;foreach($r['inline'] as $i)$allowed[$i['path']]=true;}
  $files=[];$bytes=0;
  abort_unless(array_is_list($media)&&count($media)<=200,422,'Invalid media list.');
  foreach($media as $item){
   $path=$item['path']??null;$data=$item['data']??null;
   abort_unless(is_string($path)&&isset($allowed[$path])&&!isset($files[$path])&&is_string($data)&&strlen($data)<=14*1024*1024,422,'Media must match a unique article reference.');
   $decoded=base64_decode($data,true);abort_unless(is_string($decoded)&&strlen($decoded)>0&&strlen($decoded)<=10*1024*1024,422,'Invalid media bytes.');
   $bytes+=strlen($decoded);abort_unless($bytes<=12*1024*1024,422,'Article media exceeds the 12 MB transfer limit.');$files[$path]=$decoded;
  }
  $this->space($bytes);if(!$files)return [null,0];
  $disk=Storage::disk('local');$dir='sites/'.app(CurrentSite::class)->id().'/imports/transfers';$disk->makeDirectory($dir);
  $path=$dir.'/transfer-'.$transfer.'-'.Str::uuid().'.zip';$zip=new \ZipArchive();
  if($zip->open($disk->path($path),\ZipArchive::CREATE|\ZipArchive::EXCL)!==true)throw new \RuntimeException('Cannot create temporary archive.');
  try{foreach($files as $name=>$data)if(!$zip->addFromString($name,$data))throw new \RuntimeException('Cannot write temporary archive.');if(!$zip->close())throw new \RuntimeException('Cannot finalise temporary archive.');}
  catch(\Throwable $e){try{$zip->close();}catch(\Throwable){}$disk->delete($path);throw $e;}
  return [$path,$bytes];
 }
 public function article(WordPressTransfer $t,array $d):array{
  abort_unless(in_array($t->status,['preflight','importing'],true),409,'Transfer not accepting articles.');
  $row=$d['article']??null;$media=$d['media']??[];$id=$row['ID']??null;
  abort_unless(is_array($row)&&is_int($id)&&$id>0&&$id<=$t->through&&($row['post_type']??null)==='post'&&($row['post_status']??null)==='publish'&&($row['post_password']??null)===''&&is_array($media),422,'Only public source posts may be transferred.');
  // View counters can change on a live source without changing editorial content.
  $stable=$row;
  if(is_array($stable['metadata']??null)&&array_is_list($stable['metadata'])){
   $stable['metadata']=array_values(array_filter($stable['metadata'],fn($m)=>!is_array($m)||!in_array($m['key']??$m['meta_key']??null,['views','post_views_count'],true)));
  }
  if(($stable['metadata']??null)===[])unset($stable['metadata']);
  $digest=hash('sha256',json_encode([$stable,$media],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
  $item=WordPressTransferItem::where('wordpress_transfer_id',$t->id)->where('legacy_id',$id)->first();
  $audit=$t->status==='preflight';$cursor=$audit?$t->audit_cursor:$t->import_cursor;
  if($id<=$cursor){abort_unless($item&&hash_equals($item->digest,$digest),409,'Source changed; create a new transfer.');return $this->status($t);}
  if($audit){abort_unless(!$item&&$t->audited<$t->total,409,'Invalid preflight cursor.');}
  else{
   $next=WordPressTransferItem::where('wordpress_transfer_id',$t->id)->where('legacy_id','>',$cursor)->orderBy('legacy_id')->first();
   abort_unless($item&&$next&&$next->id===$item->id&&hash_equals($item->digest,$digest),409,'Source content or media changed after preflight; create a new transfer.');
  }
  $zip=null;$bytes=0;$migration=app(WordPressMigration::class);
  try{
   if($audit){
    $source=app(WordPressExport::class)->readRowsResilient([$row],$t->language);
    $quarantine=$source['quarantine']??[];$state='quarantined';$report=$quarantine[0]??[];
    if($source['articles']){
     if($t->incremental_baseline===null||$id>$t->incremental_baseline)[$zip,$bytes]=$this->archive($source,$media,$t->id);
     $preview=$migration->inspect($source,$zip,true);$report=$preview['preview'][0];$r=$source['articles'][0];
     $state=match($report['status']){'Conflict'=>'quarantined','Existing','Review'=>'existing',default=>($report['missing']||!empty($r['migration_issues'])?'held':'ready')};
     if($t->incremental_baseline!==null){
      if($report['status']==='Review')$report['details']='Source changed or comparison baseline unavailable; existing editorial record retained.';
      if($report['status']==='New'&&$id<=$t->incremental_baseline){
       $state='quarantined';$report['details']='Missing historical ID at or below completed transfer baseline; no automatic restoration.';$report['missing']=0;
      }elseif($report['status']==='New'){
       $plan=ConnectorIncremental::plan($t,$r);
       if($plan['issues']){$state='held';$report['details']=trim(implode('; ',array_filter([$report['details']??'',implode('; ',$plan['issues'])])));}
      }
     }
    }
    DB::transaction(function()use($t,$id,$digest,$state,$report,$bytes){
     WordPressTransferItem::create(['wordpress_transfer_id'=>$t->id,'legacy_id'=>$id,'digest'=>$digest,'state'=>$state,'report'=>$report]);
     $t->audit_cursor=$id;$t->audited++;$t->{$state}++;$t->media_bytes+=$bytes;$t->save();
    });
   }else{
    if(in_array($item->state,['ready','held'],true)){
     if(!$item->job_id){
      $source=app(WordPressExport::class)->readRowsResilient([$row],$t->language);abort_unless(count($source['articles'])===1,409,'Source no longer valid.');
      [$zip,$bytes]=$this->archive($source,$media,$t->id);$preview=$migration->inspect($source,$zip,true);$p=$preview['preview'][0];
      abort_if($p['status']==='Conflict',409,'Target article conflicts; review manually.');
      if($p['missing'])$source['articles'][0]['migration_issues'][]='Missing or unsupported media: '.$p['details'];
      if($t->incremental_baseline!==null){
       $plan=ConnectorIncremental::plan($t,$source['articles'][0]);
       $source['articles'][0]['migration_issues']=array_values(array_unique(array_merge($source['articles'][0]['migration_issues']??[],$plan['issues'])));
       if($item->state==='held')$source['articles'][0]['migration_issues'][]='Preflight requires editorial review.';
      }
      // No paid translation before explicit release, even on production.
      $source['articles'][0]['defer_translation']=true;
      DB::transaction(function()use($item,$migration,$source,$zip,$t){$job=$migration->preview($source,$zip,true,false,$t->user_id,null,true,null,$t->incremental_baseline!==null?$t->id:null);$item->update(['job_id'=>$job->id]);});
      $zip=null;
     }
     $job=WordPressImport::findOrFail($item->job_id);
     abort_unless((int)$job->user_id===(int)$t->user_id&&in_array($job->status,['ready','running','completed'],true),409,'Pending import cannot resume.');
     $job=$migration->advance($job->id,$t->user_id,1,null,$t->incremental_baseline!==null?$t->id:null);abort_unless($job->status==='completed',409,'Import remains pending.');
     $result=$job->report['results'][0]??[];$a=Article::find($result['article_id']??0);
     $item->article_id=$a?->id;$item->article_revision=$a?->revision;
     $item->state=$job->imported?($result['status']==='held_draft'?'imported_held':'imported_ready'):'existing';
    }
    DB::transaction(function()use($t,$item,$id){$item->save();$t->import_cursor=$id;$t->processed++;$t->save();});
   }
   return $this->status($t);
  }finally{if($zip)Storage::disk('local')->delete($zip);}
 }
 public function finish(WordPressTransfer $t):array{
  if($t->status==='preflight'){abort_unless($t->audited===$t->total&&$t->audit_cursor===$t->through,409,'Preflight incomplete or source changed.');$t->update(['status'=>'awaiting_approval']);}
  elseif($t->status==='importing'){abort_unless($t->processed===$t->total&&$t->import_cursor===$t->through,409,'Import incomplete.');$t->update(['status'=>'completed']);}
  else abort_unless(in_array($t->status,['awaiting_approval','completed'],true),409,'Transfer cannot finish.');
  return $this->status($t);
 }
 public function release(WordPressTransfer $t,array $ids,int $actor):int{
  abort_unless($t->status==='completed',409,'Complete transfer first.');$count=0;
  foreach(array_unique($ids) as $id)$count+=DB::transaction(function()use($t,$id,$actor){
   $i=WordPressTransferItem::where('wordpress_transfer_id',$t->id)->where('state','imported_ready')->whereNull('released_at')->lockForUpdate()->find($id);
   if(!$i)return 0;$a=Article::lockForUpdate()->find($i->article_id);
   if(!$a||$a->status!=='draft'||$a->revision!==$i->article_revision||!$a->published_at||$a->published_at->isFuture()||!empty($a->legacy_data['migration_issues'])||!trim($a->title)||!trim(ArticleText::plain($a->body,$a->body_format??'plain')))return 0;
   if($a->image_path&&!MediaObjects::exists($a->image_path))return 0;
   foreach($a->inline_media??[] as $ref){$m=MediaAsset::find($ref['asset_id']??0);if(!$m||!MediaObjects::exists($m->path))return 0;}
   $a->forceFill(['status'=>'published','revision'=>$a->revision+1,'import_translation'=>true])->save();
   app(Workflow::class)->record($a,'draft',$actor,'wordpress_transfer_release');$i->update(['released_at'=>now()]);return 1;
  });
  return $count;
 }
}
