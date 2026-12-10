<?php
namespace App\Services;

use App\Models\Website;
use Illuminate\Support\Facades\{Cache,Storage,Log};
use League\Flysystem\FileAttributes;

/** Read-only, bounded inventory. Never follows symlinks or modifies media. */
final class StorageInventory{
 public static function key(int $id):string{return 'platform:storage:site:'.$id;}
 public static function requestKey(int $id):string{return 'platform:storage:request:'.$id;}
 public function snapshot(int $id):?array{return Cache::get(self::key($id));}
 public function snapshots(array $ids):array{
  $keys=[];foreach($ids as $id)$keys[(int)$id]=self::key((int)$id);
  if(!$keys)return [];
  $values=Cache::many(array_values($keys));$result=[];
  foreach($keys as $id=>$key)$result[$id]=$values[$key]??null;
  return $result;
 }
 public function pendingMany(array $ids):array{
  $keys=[];foreach($ids as $id)$keys[(int)$id]=self::requestKey((int)$id);
  if(!$keys)return [];
  $values=Cache::many(array_values($keys));$result=[];
  foreach($keys as $id=>$key)$result[$id]=(bool)($values[$key]??false);
  return $result;
 }
 public function request(int $id):void{Cache::put(self::requestKey($id),true,now()->addDay());}
 public function pending(int $id):bool{return (bool)Cache::get(self::requestKey($id),false);}
 public function scan(Website $site):array{
  $id=(int)$site->id;$started=microtime(true);$deadline=$started+20;$maxFiles=300000;
  $local=['bytes'=>0,'files'=>0,'complete'=>true,'groups'=>[]];$remote=['bytes'=>0,'files'=>0,'status'=>'not_configured'];
  $disk=Storage::disk('local');$root=$disk->path('sites/'.$id);$base=realpath($disk->path(''));
  try{
   if(file_exists($root)||is_link($root)){
    $real=realpath($root);
    if(!$base||!$real||is_link($root)||$real!==rtrim($base,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'sites'.DIRECTORY_SEPARATOR.$id)throw new \RuntimeException('Invalid storage root.');
    $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($real,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::LEAVES_ONLY);
    foreach($iterator as $entry){
     if(microtime(true)>$deadline||$local['files']>=$maxFiles){$local['complete']=false;break;}
     if($entry->isLink()||!$entry->isFile())continue;
     $relative=substr($entry->getPathname(),strlen($real)+1);$dir=explode(DIRECTORY_SEPARATOR,$relative,2)[0];
     $group=in_array($dir,['articles','library','watermarked','imports','audio','ads','logos','objects'],true)?$dir:'other';
     $size=$entry->getSize();$local['bytes']+=$size;$local['files']++;
     $local['groups'][$group]??=['bytes'=>0,'files'=>0];$local['groups'][$group]['bytes']+=$size;$local['groups'][$group]['files']++;
    }
   }
  }catch(\Throwable $e){$local['complete']=false;Log::warning('Local storage inventory incomplete',['website_id'=>$id,'exception'=>get_class($e)]);}
  // Even if new uploads use local storage, existing remote originals may still exist.
  if(config('filesystems.disks.news_objects.bucket')||config('filesystems.news_media')==='s3'||\App\Models\PublisherStorageProfile::where('website_id',$id)->where('purpose','media')->exists()){
   $remote['status']='complete';
   try{
    foreach(app(\App\Hosting\PublisherStorage::class)->objectSources($site) as $source)foreach($source['disk']->getDriver()->listContents($source['prefix'],true) as $entry){
     if(microtime(true)>$deadline||$remote['files']>=$maxFiles){$remote['status']='partial';break 2;}
     if(!$entry instanceof FileAttributes)continue;
     if(!str_starts_with($entry->path(),rtrim($source['prefix'],'/').'/')){$remote['status']='partial';continue;}
     if(!$source['uuid']&&preg_match('~^sites/[0-9]+/objects/b-[a-f0-9-]{36}/~',$entry->path()))continue;
     if(!\App\Hosting\PublisherStorage::ownsObject($source,$entry->path())||$entry->fileSize()===null){$remote['status']='partial';continue;}
     $remote['bytes']+=$entry->fileSize();$remote['files']++;
    }
   }catch(\Throwable $e){$remote['status']='unavailable';Log::warning('Object storage inventory unavailable',['website_id'=>$id,'exception'=>get_class($e)]);}
  }
  $result=['measured_at'=>now()->toIso8601String(),'local'=>$local,'remote'=>$remote,'duration_ms'=>(int)((microtime(true)-$started)*1000)];
  Cache::put(self::key($id),$result,now()->addDays(7));Cache::forget(self::requestKey($id));return $result;
 }
 public function run(int $limit=3):int{
  $lock=Cache::lock('platform:storage:inventory-lock',600);
  if(!$lock->get())return 0;
  try{
   $due=[];$now=now()->timestamp;
   foreach(Website::whereNull('remote_server_id')->select('id','publisher_profile')->lazyById(100) as $site){
    $snapshot=$this->snapshot($site->id);$stamp=$snapshot?strtotime($snapshot['measured_at']):0;$requested=$this->pending($site->id);
    if($requested||$stamp<$now-1800)$due[]=['id'=>$site->id,'priority'=>$requested?0:1,'stamp'=>$stamp];
   }
   usort($due,fn($a,$b)=>[$a['priority'],$a['stamp'],$a['id']]<=>[$b['priority'],$b['stamp'],$b['id']]);
   $count=0;$start=microtime(true);
   foreach(array_slice($due,0,max(1,min(10,$limit))) as $row){
    if(microtime(true)-$start>45)break;
    if($site=Website::find($row['id'])){$this->scan($site);$count++;}
   }
   return $count;
  }finally{$lock->release();}
 }
}
