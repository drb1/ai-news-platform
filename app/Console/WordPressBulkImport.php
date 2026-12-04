<?php
namespace App\Console;
use App\Import\{WordPressBulkSource,WordPressExport,WordPressMigration};
use App\Models\{User,Website,WordPressImport};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class WordPressBulkImport{
 public function run(Website $site,User $owner,WordPressBulkSource $source,string $prefix,string $sourceId,string $mediaRoot,int $batch,int $maxBatches,string $language,bool $execute,bool $publish,callable $report):void{
  if(!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new \RuntimeException('Import author must be a target website owner.');
  if($publish&&config('lnn.deployment_role')!=='staging')throw new \RuntimeException('Published pilot imports require staging.');
  if(!preg_match('/^[A-Za-z0-9_-]{1,100}$/D',$sourceId)||!in_array($language,['ne','en'],true)||$batch<1||$batch>50||$maxBatches<0)throw new \RuntimeException('Invalid bulk import options.');
  $root=realpath($mediaRoot);if(!$root||!is_dir($root))throw new \RuntimeException('Media root must be an existing server-side uploads directory.');
  app(CurrentSite::class)->run($site,function()use($site,$owner,$source,$prefix,$sourceId,$root,$batch,$maxBatches,$language,$execute,$publish,$report){
   $disk=Storage::disk('local');$dir='sites/'.$site->id.'/imports';$disk->makeDirectory($dir);
   $key=hash('sha256',$sourceId.'|'.$prefix);$checkpoint=$disk->path($dir.'/bulk-'.$key.'.json');
   $lock=fopen($checkpoint.'.lock','c');if(!$lock)throw new \RuntimeException('Cannot open migration lock.');
   if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new \RuntimeException('This migration is already running.');}
   try{
    $state=['source_id'=>$sourceId,'prefix'=>$prefix,'owner'=>$owner->id,'language'=>$language,'publish'=>$publish,'through'=>$source->through(),'after'=>0,'pending'=>null,'next'=>null];
    if($execute&&is_file($checkpoint)){
     $saved=json_decode(file_get_contents($checkpoint),true,512,JSON_THROW_ON_ERROR);
     foreach(['source_id','prefix','owner','language','publish'] as $field)if(($saved[$field]??null)!==$state[$field])throw new \RuntimeException('Checkpoint options changed. Reuse original options.');
     $state=$saved;
    }
    if($execute)$this->save($checkpoint,$state);
    $report(($execute?'Execute':'Dry run').': source IDs through '.$state['through'].', starting after '.$state['after'].'.');
    $migration=app(WordPressMigration::class);$count=0;
    while(!$maxBatches||$count<$maxBatches){
     if($execute&&$state['pending']){
      $job=WordPressImport::findOrFail($state['pending']);
      if($job->status==='cancelled')throw new \RuntimeException('Pending import was cancelled; use a new source ID to recheck the archive.');
     }else{
      $page=$source->batch($state['after'],$state['through'],$batch);
      if(!$page['tables']){$report('Archive range complete.');return;}
      $normalized=app(WordPressExport::class)->readTables($page['tables'],$prefix,$language);
      $zip=$this->zip($root,$dir,$normalized);
      try{
       $preview=$migration->inspect($normalized,$zip);
       $report('Through ID '.$page['last'].': '.$preview['new'].' new, '.$preview['existing'].' existing, '.$preview['conflicts'].' conflicts, '.$preview['missing_media'].' missing media, '.$preview['comments'].' comments.');
       foreach($preview['preview'] as $row)if($row['missing']||$row['status']==='Conflict')$report('Review post '.$row['id'].': '.$row['status'].', missing images '.$row['missing'].'.');
       foreach($preview['warnings'] as $warning)$report($warning);
       if($preview['conflicts']||$preview['missing_media'])throw new \RuntimeException('Batch blocked. Correct conflicts or media and rerun; checkpoint has not advanced.');
       if(!$execute){$state['after']=$page['last'];$count++;continue;}
       $job=$migration->preview($normalized,$zip,false,$publish,$owner->id);
       $zip=null;
       $state['pending']=$job->id;$state['next']=$page['last'];$this->save($checkpoint,$state);
      }finally{if($zip)$disk->delete($zip);}
     }
     while($job->status!=='completed'){
      if(!in_array($job->status,['ready','running'],true))throw new \RuntimeException('Pending import is not resumable; review the import history.');
      $job=$migration->advance($job->id,$owner->id,5);
     }
     $state['after']=$state['next'];$state['next']=null;$state['pending']=null;$this->save($checkpoint,$state);$count++;
     $report('Committed through ID '.$state['after'].': '.$job->imported.' imported, '.$job->skipped.' skipped.');
    }
    $report('Batch limit reached.');
   }finally{flock($lock,LOCK_UN);fclose($lock);}
  });
 }
 private function save(string $path,array $state):void{
  $tmp=tempnam(dirname($path),'checkpoint-');if($tmp===false)throw new \RuntimeException('Cannot create checkpoint.');
  try{if(file_put_contents($tmp,json_encode($state,JSON_THROW_ON_ERROR))===false||!rename($tmp,$path))throw new \RuntimeException('Cannot save checkpoint.');}
  finally{if(is_file($tmp))unlink($tmp);}
 }
 private function zip(string $root,string $dir,array $source):?string{
  $paths=[];foreach($source['articles'] as $row){if($row['image'])$paths[$row['image']]=true;foreach($row['inline'] as $image)$paths[$image['path']]=true;}
  $files=[];foreach(array_keys($paths) as $path){
   $file=realpath($root.DIRECTORY_SEPARATOR.$path);
   if($file&&str_starts_with($file,rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)&&is_file($file)&&filesize($file)>0&&filesize($file)<=10*1024*1024)$files[$path]=$file;
  }
  if(!$files)return null;
  $disk=Storage::disk('local');$name=$dir.'/bulk-'.Str::uuid().'.zip';$zip=new \ZipArchive();
  if($zip->open($disk->path($name),\ZipArchive::CREATE|\ZipArchive::EXCL)!==true)throw new \RuntimeException('Cannot create temporary batch archive.');
  try{
   foreach($files as $path=>$file)if(!$zip->addFile($file,$path))throw new \RuntimeException('Cannot add media to temporary batch archive.');
   if(!$zip->close())throw new \RuntimeException('Cannot finalize temporary batch archive.');
  }catch(\Throwable $e){try{$zip->close();}catch(\Throwable){}$disk->delete($name);throw $e;}
  return $name;
 }
}
