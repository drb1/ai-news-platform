<?php
namespace App\Console;
use App\Import\{CmsBulkSource,WordPressMigration,MigrationRetry,BulkMigrationMonitor,ProductionIncremental};
use App\Models\{Article,User,Website,WordPressImport};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Storage,Log};
use Illuminate\Support\Str;

final class WordPressBulkImport{
 public function run(Website $site,User $owner,CmsBulkSource $source,string $prefix,string $sourceId,string $mediaRoot,int $batch,int $maxBatches,string $language,bool $execute,bool $publish,callable $report,bool $incremental=false,bool $resilient=false,bool $audit=false,int $onlyId=0,int $minFreeMb=0,?array $production=null):void{
  if(!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new \RuntimeException('Import author must be a target website owner.');
  if($production!==null){
   if(!$incremental||!$resilient||$audit||$onlyId||!($source instanceof \App\Import\WordPressBulkSource)||$minFreeMb<15360)throw new \RuntimeException('Production incremental mode requires WordPress, --incremental, --resilient and a 15 GiB disk reserve; no single-record recovery.');
   if(ProductionIncremental::options($site,$owner->id,$production['domain'],$production['baseline'],$production['fallback'])!=$production)throw new \RuntimeException('Invalid production incremental options.');
  }elseif($publish&&config('lnn.deployment_role')!=='staging')throw new \RuntimeException('Published pilot imports require staging.');
  if(!preg_match('/^[A-Za-z0-9_-]{1,100}$/D',$sourceId)||!in_array($language,['ne','en'],true)||$batch<1||$batch>50||$maxBatches<0)throw new \RuntimeException('Invalid bulk import options.');
  if(($resilient||$audit||$onlyId)&&!($source instanceof \App\Import\WordPressBulkSource))throw new \RuntimeException('Resilient, preflight and individual retry options require a WordPress database source.');
  if($audit&&(!$resilient||$execute)||$onlyId<0||$minFreeMb<0||$onlyId&&$incremental)throw new \RuntimeException('Invalid preflight or individual retry options.');
  if(app()->isDownForMaintenance())throw new \RuntimeException('Bulk migration is paused during maintenance.');
  $root=realpath($mediaRoot);if(!$root||!is_dir($root))throw new \RuntimeException('Media root must be an existing server-side uploads directory.');
  app(CurrentSite::class)->run($site,function()use($site,$owner,$source,$prefix,$sourceId,$root,$batch,$maxBatches,$language,$execute,$publish,$report,$incremental,$resilient,$audit,$onlyId,$minFreeMb,$production){
   $disk=Storage::disk('local');$dir=BulkMigrationMonitor::directory();$disk->makeDirectory($dir);
   $key=BulkMigrationMonitor::key($sourceId.($production!==null?'|production-incremental':'').($audit?'|audit':'').($onlyId?'|id:'.$onlyId:''),$prefix);$record=$execute||$audit;$checkpoint=BulkMigrationMonitor::path($key);
   $lock=fopen($checkpoint.'.lock','c');if(!$lock)throw new \RuntimeException('Cannot open migration lock.');
   if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new \RuntimeException('This migration is already running.');}
   $state=null;$valid=false;
   $persist=function()use(&$state,$record,$checkpoint){if($record){$state['updated_at']=now()->toIso8601String();$this->save($checkpoint,$state);}};
   $retry=function($n)use(&$state,$persist,$report){$state['retries']++;$state['status']='retrying';$persist();$report('Transient error; retry '.$n.' of 2.');};
   try{
    $through=$onlyId?:$source->through();$start=$onlyId?$onlyId-1:0;$total=$source->countThrough($through)-$source->countThrough($start);if($onlyId&&$total!==1)throw new \RuntimeException('Requested article is not an eligible published source record.');
    $state=['source_id'=>$sourceId,'prefix'=>$prefix,'adapter'=>$source->identity(),'owner'=>$owner->id,'language'=>$language,'publish'=>$publish,'through'=>$through,'after'=>$start,'pending'=>null,'next'=>null,'total'=>$total,'resilient'=>$resilient,'audit'=>$audit,'only_id'=>$onlyId,'quarantined'=>0,'held'=>0,'missing_media'=>0,'pending_quarantined'=>0,'pending_held'=>0,'pending_missing'=>0,'processed'=>0,'imported'=>0,'skipped'=>0,'review'=>0,'retries'=>0,'round'=>1,'compare'=>$incremental,'production_incremental'=>$production,'status'=>'running','error'=>null];
    if($record&&is_file($checkpoint)){
     $saved=json_decode(file_get_contents($checkpoint),true,512,JSON_THROW_ON_ERROR);
     foreach(['source_id','prefix','owner','language','publish'] as $field)if(($saved[$field]??null)!==$state[$field])throw new \RuntimeException('Checkpoint options changed. Reuse original options.');
     foreach(['resilient','audit','only_id'] as $field)if(($saved[$field]??($field==='only_id'?0:false))!==$state[$field])throw new \RuntimeException('Checkpoint mode changed. Use a new source ID.');
     if(($saved['adapter']??'wordpress')!==$state['adapter'])throw new \RuntimeException('Checkpoint belongs to a different source adapter.');
     if(($saved['production_incremental']??null)!=$production)throw new \RuntimeException('Production baseline, domain or fallback changed. Reuse the original options.');
     $complete=($saved['status']??null)==='completed'||(empty($saved['pending'])&&($saved['after']??0)>=($saved['through']??0));
     if($incremental&&$complete){$state['round']=($saved['round']??1)+1;$state['compare']=true;}
     else{
      $state=array_replace($state,$saved);$state['total']=$source->countThrough($state['through'])-$source->countThrough($start);
      if(!isset($saved['processed']))$state['processed']=$source->countThrough($state['after'])-$source->countThrough($start);
      if($complete){$state['status']='completed';$valid=true;$persist();$report('Archive range already complete. Use --incremental for a new snapshot.');return;}
     }
    }
    $valid=true;$state['status']='running';$state['error']=null;$persist();
    $report(($audit?'Preflight':($execute?'Execute':'Dry run')).': source IDs through '.$state['through'].', starting after '.$state['after'].'.');
    $migration=app(WordPressMigration::class);$count=0;
    while(!$maxBatches||$count<$maxBatches){
     if(app()->isDownForMaintenance()){$state['status']='paused';$persist();$report('Paused for maintenance.');return;}
     if($production!==null){
      $fresh=Website::findOrFail($site->id);
      ProductionIncremental::assertTarget($fresh,$owner->id);
      if($fresh->domain!==$production['domain'])throw new \RuntimeException('Target domain changed; stop this import.');
     }
     $state['status']='running';$persist();
     $this->space($disk->path($dir),$minFreeMb);
     if($execute&&$state['pending']){
      $job=WordPressImport::findOrFail($state['pending']);
      if($job->status==='cancelled')throw new \RuntimeException('Pending import was cancelled; use a new source ID to recheck the archive.');
     }else{
      $page=MigrationRetry::run(fn()=>$source->batch($state['after'],$state['through'],$batch),$retry);
      if(!$page['tables']){$state['status']='completed';$persist();$report('Archive range complete.');return;}
      $normalized=$resilient?$source->normalizeResilient($page,$language):$source->normalize($page,$language);
      // Never read or copy existing articles' image files during a production catch-up.
      if($production!==null){
       $existingIds=Article::whereIn('legacy_id',array_column($normalized['articles'],'legacy_id'))->pluck('legacy_id')->map(fn($id)=>(int)$id)->all();
       $mediaSource=$normalized;
       $mediaSource['articles']=array_values(array_filter($normalized['articles'],fn($row)=>(int)$row['legacy_id']>$production['baseline']&&!in_array((int)$row['legacy_id'],$existingIds,true)));
       $zip=$this->zip($root,$dir,$mediaSource,$resilient,$minFreeMb);
       $recovered=array_column($mediaSource['articles'],null,'legacy_id');
       foreach($normalized['articles'] as &$row)if(isset($recovered[$row['legacy_id']]))$row=$recovered[$row['legacy_id']];
       unset($row);
      }else $zip=$this->zip($root,$dir,$normalized,$resilient,$minFreeMb);
      try{
       $preview=$migration->inspect($normalized,$zip,$state['compare']);
       $report('Through ID '.$page['last'].': '.$preview['new'].' new, '.$preview['existing'].' existing, '.$preview['review'].' review, '.$preview['conflicts'].' conflicts, '.$preview['missing_media'].' missing media, '.$preview['comments'].' comments.');
       foreach($preview['preview'] as $row)if($row['missing']||in_array($row['status'],['Conflict','Review'],true))$report('Review post '.$row['id'].': '.$row['status'].', missing images '.$row['missing'].'.');
       foreach($preview['warnings'] as $warning)$report($warning);
       if($resilient){
        $quarantine=$normalized['quarantine']??[];$eligible=[];$held=0;$rows=[];
        $byId=array_column($preview['preview'],null,'id');
        foreach($normalized['articles'] as $row){
         $p=$byId[$row['legacy_id']];
         if($p['status']==='Conflict'){$p['status']='Quarantined';$p['details']='Existing legacy ID or slug collision; target unchanged.';$quarantine[]=$p;continue;}
         if($production!==null&&$p['status']==='New'&&(int)$row['legacy_id']<=$production['baseline']){$p['status']='Quarantined';$p['details']='Missing historical ID at or below reviewed baseline; no automatic restoration.';$quarantine[]=$p;continue;}
         if($production!==null&&$p['status']==='New'){$plan=ProductionIncremental::categories($row,$production['fallback']);$row['migration_issues']=array_values(array_unique(array_merge($row['migration_issues']??[],$plan['issues'])));$row['defer_translation']=true;}
         if($p['status']==='New'&&$p['missing'])$row['migration_issues'][]='Missing or unsupported media: '.$p['details'];
         if($p['status']==='New'&&!empty($row['migration_issues'])){$held++;$p['status']='Held draft';$p['details']=implode('; ',$row['migration_issues']);}
         $eligible[]=$row;$rows[]=$p;
        }
        $normalized['articles']=$eligible;
        $issues=count($quarantine);$missing=$preview['missing_media'];
        $report('Resilient batch: '.count($eligible).' importable, '.$held.' held drafts, '.$issues.' quarantined.');
        foreach($quarantine as $p)$report('Quarantine post '.$p['id'].': '.$p['details']);
        if($record)$this->save(BulkMigrationMonitor::batchReport($key,$state['round'],$page['last']),['preview'=>array_merge($rows,$quarantine),'warnings'=>$preview['warnings']]);
        if(!$execute||!$eligible){
         $state['processed']+=count($eligible)+$issues;$state['quarantined']+=$issues;$state['held']+=$held;$state['missing_media']+=$missing;$state['after']=$page['last'];$count++;$persist();continue;
        }
        $state['pending_quarantined']=$issues;$state['pending_held']=$held;$state['pending_missing']=$missing;
       }elseif($preview['conflicts']||$preview['missing_media']){
        if($execute){$state['error']='blocked_validation';$state['blocked_preview']=$preview;$persist();}
        throw new \RuntimeException('Batch blocked. Correct conflicts or media and rerun; checkpoint has not advanced.');
       }
       if(!$execute){$state['after']=$page['last'];$count++;continue;}
       unset($state['blocked_preview']);
       $job=$migration->preview($normalized,$zip,$resilient,$publish,$owner->id,$key,$state['compare'],$production);
       $zip=null;
       $state['pending']=$job->id;$state['next']=$page['last'];$persist();
      }finally{if($zip)$disk->delete($zip);}
     }
     while($job->status!=='completed'){
      if(!in_array($job->status,['ready','running'],true))throw new \RuntimeException('Pending import is not resumable; review the import history.');
      if(app()->isDownForMaintenance()){$state['status']='paused';$persist();$report('Paused for maintenance.');return;}
      $job=MigrationRetry::run(fn()=>$migration->advance($job->id,$owner->id,5,$production),$retry);
      $state['status']='running';$persist();
     }
     $state['after']=$state['next'];$state['next']=null;$state['pending']=null;
     $state['processed']+=$job->processed+($state['pending_quarantined']??0);$state['quarantined']+=($state['pending_quarantined']??0);$state['held']+=($state['pending_held']??0);$state['missing_media']+=($state['pending_missing']??0);$state['pending_quarantined']=$state['pending_held']=$state['pending_missing']=0;$state['imported']+=$job->imported;$state['skipped']+=$job->skipped;$state['review']+=(int)($job->report['review']??0);
     $persist();$count++;
     $report('Committed through ID '.$state['after'].': '.$job->imported.' imported, '.$job->skipped.' skipped.');
    }
    $state['status']=$state['after']>=$state['through']?'completed':'paused';$persist();$report('Batch limit reached.');
   }catch(\Throwable $e){
    if($valid&&$record&&is_array($state)){
     $state['status']='blocked';$state['error']=$state['error']??(MigrationRetry::transient($e)?'retry_exhausted':'review_server_logs');
     try{$persist();}catch(\Throwable){Log::warning('Bulk migration checkpoint could not be updated',['website_id'=>$site->id]);}
    }
    throw $e;
   }finally{flock($lock,LOCK_UN);fclose($lock);}
  });
 }
 private function save(string $path,array $state):void{
  $tmp=tempnam(dirname($path),'checkpoint-');if($tmp===false)throw new \RuntimeException('Cannot create checkpoint.');
  try{if(file_put_contents($tmp,json_encode($state,JSON_THROW_ON_ERROR))===false||!rename($tmp,$path))throw new \RuntimeException('Cannot save checkpoint.');}
  finally{if(is_file($tmp))unlink($tmp);}
 }
 private function space(string $path,int $minimumMb,int $extra=0):void{
  $free=disk_free_space($path);if($free===false||$free<$minimumMb*1048576+$extra)throw new \RuntimeException('Insufficient free space for migration; free space or move storage before resuming.');
 }
 private function zip(string $root,string $dir,array &$source,bool $resilient=false,int $minimumMb=0):?string{
  $files=[];$size=0;
  if($resilient){
   $allPaths=[];$convertedBytes=0;
   foreach($source['articles'] as $row){
    if($row['image'])$allPaths[$row['image']]=array_unique(array_merge($allPaths[$row['image']]??[],$row['media_candidates']??[]));
    foreach($row['inline'] as $image)$allPaths[$image['path']]??=[];
   }
   foreach($allPaths as $path=>$candidates){
    $files[$path]=\App\Import\LegacyMedia::resolve($root,$path,$candidates);
    $convertedBytes+=strlen($files[$path]['png']??'');
    if($convertedBytes>32*1024*1024)throw new \RuntimeException('Too many converted images in this batch; resume with a smaller --batch value.');
   }
   foreach($source['articles'] as &$row){
    $paths=[];if($row['image'])$paths[$row['image']]=$row['media_candidates']??[];
    foreach($row['inline'] as $image)$paths[$image['path']]??=[];
    foreach($paths as $path=>$candidates){
     $resolved=$files[$path];if(!$resolved)continue;
     if($resolved['path']!==$path||$resolved['converted']){
      $reason=$resolved['path']!==$path?'Verified attachment derivative: '.$resolved['path']:'Original format converted';
      if($resolved['converted'])$reason.=$resolved['gif']?' (GIF first frame converted to PNG; animation not retained)':' (BMP converted to PNG)';
      $row['migration_issues'][]=$reason;$row['migration_media_recovery'][$path]=$resolved['path'];
     }
    }
   }
   unset($row);$files=array_filter($files);
  }else{
   $paths=[];foreach($source['articles'] as $row){if($row['image'])$paths[$row['image']]=true;foreach($row['inline'] as $image)$paths[$image['path']]=true;}
   foreach(array_keys($paths) as $path)if($file=\App\Import\LegacyMedia::file($root,$path))$files[$path]=['file'=>$file,'png'=>null];
  }
  foreach($files as $f)$size+=$f['png']!==null?strlen($f['png']):filesize($f['file']);
  $this->space(Storage::disk('local')->path($dir),$minimumMb,$size*3);
  if(!$files)return null;
  $disk=Storage::disk('local');$name=$dir.'/bulk-'.Str::uuid().'.zip';$zip=new \ZipArchive();
  if($zip->open($disk->path($name),\ZipArchive::CREATE|\ZipArchive::EXCL)!==true)throw new \RuntimeException('Cannot create temporary batch archive.');
  try{
   foreach($files as $path=>$file)if(!($file['png']!==null?$zip->addFromString($path,$file['png']):$zip->addFile($file['file'],$path)))throw new \RuntimeException('Cannot add media to temporary batch archive.');
   if(!$zip->close())throw new \RuntimeException('Cannot finalize temporary batch archive.');
  }catch(\Throwable $e){try{$zip->close();}catch(\Throwable){}$disk->delete($name);throw $e;}
  return $name;
 }
}
