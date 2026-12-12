<?php
namespace App\Console;

use App\Editorial\MediaObjects;
use Illuminate\Support\Facades\{DB,Storage};

final class NewsObjectBackup{
 public function required():bool{
  if(\App\Models\PublisherStorageProfile::where('purpose','media')->exists()||config('filesystems.news_media')==='s3'||config('filesystems.disks.news_objects.bucket'))return true;
  return DB::table('articles')->where('image_path','like','sites/%/objects/%')->exists()||DB::table('media_assets')->where('path','like','sites/%/objects/%')->exists();
 }
 /** Previously verified migration copies are usable only for local-mode publishers.
  * The UUID object names are immutable; never trust a manifest without checking bytes.
  */
 public function cachedCopy(int $siteId,string $path,?int $size,array $manifest,string $target):bool{
  if(!isset($manifest[$path]))return false;
  $prefix='sites/'.$siteId.'/objects/';
  if(!str_starts_with($path,$prefix)||!MediaObjects::remote($path)||preg_match('~(?:^|/)\\.{1,2}(?:/|$)~',$path))throw new \RuntimeException('Invalid cached object path.');
  $entry=$manifest[$path];$expected='sites/'.$siteId.'/restored-objects/'.substr($path,strlen($prefix));$local=Storage::disk('local');
  if(!is_array($entry)||($entry['local']??null)!==$expected||!is_int($entry['bytes']??null)||$size!==$entry['bytes']||!is_string($entry['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$entry['sha256'])||!$local->exists($expected)||$local->size($expected)!==$size||!hash_equals($entry['sha256'],(string)hash_file('sha256',$local->path($expected))))throw new \RuntimeException('Cached object verification failed.');
  $in=fopen($local->path($expected),'rb');$out=fopen($target,'xb');
  try{if(!is_resource($in)||!is_resource($out)||stream_copy_to_stream($in,$out)!==$size)throw new \RuntimeException('Cached object copy failed.');}
  finally{if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);}
  if(!hash_equals($entry['sha256'],(string)hash_file('sha256',$target)))throw new \RuntimeException('Cached object checksum mismatch.');
  return true;
 }
 public function backup(string $destination,int $minimumFree=0):int{
  if($minimumFree<0)throw new \RuntimeException('Invalid backup disk reserve.');
  $root=realpath($destination);if(!$root||!is_dir($root)||!is_writable($root))throw new \RuntimeException('Backup destination must be an existing writable private directory.');
  // Check historical references even if no active object profile remains.

  $count=0;
  foreach(\App\Models\Website::cursor() as $site){
   $manifest=[];$local=Storage::disk('local');$manifestPath='sites/'.$site->id.'/imports/remote-local-copy.json';
   if(($site->publisher_profile['media_storage_mode']??null)==='local'&&$local->exists($manifestPath)){
    $manifest=json_decode($local->get($manifestPath),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($manifest))throw new \RuntimeException('Invalid migration copy manifest.');
   }
   foreach(app(\App\Hosting\PublisherStorage::class)->objectSources($site) as $source)foreach($source['disk']->getDriver()->listContents($source['prefix'],true) as $item){
   $disk=$source['disk'];if(!$source['uuid']&&preg_match('~^sites/[0-9]+/objects/b-[a-f0-9-]{36}/~',$item->path()))continue;
   if(!$item->isFile()||!MediaObjects::remote($item->path()))continue;
   $path=$item->path();
   if(!\App\Hosting\PublisherStorage::ownsObject($source,$path)||preg_match('~(?:^|/)\\.{1,2}(?:/|$)~',$path))throw new \RuntimeException('Invalid object namespace.');
   if($minimumFree>0){
    $bytes=$item->fileSize();$free=disk_free_space($root);
    if(!is_int($bytes)||$bytes<0||$free===false||$free-$bytes<$minimumFree)throw new \RuntimeException('Insufficient disk reserve for remote media capture.');
   }
   $target=$root.DIRECTORY_SEPARATOR.$path;
   $dir=dirname($target);
   if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Cannot create object backup directory.');
   if(is_link($target)||file_exists($target))throw new \RuntimeException('Object backup destination is not empty.');
   if($this->cachedCopy((int)$site->id,$path,$item->fileSize(),$manifest,$target)){$count++;continue;}
   $input=$disk->readStream($path);$output=fopen($target,'xb');
   try{if(!is_resource($input)||!is_resource($output)||stream_copy_to_stream($input,$output)!==$item->fileSize())throw new \RuntimeException('Incomplete object backup.');}
   finally{if(is_resource($input))fclose($input);if(is_resource($output))fclose($output);}
   $count++;
  }
  }
  // A missing object is a failed backup, not an apparently successful archive.
  foreach([['articles','image_path'],['media_assets','path']] as [$table,$field]){
   foreach(DB::table($table)->where($field,'like','sites/%/objects/%')->select('id',$field)->lazyById(100) as $row){
    $path=$row->{$field};if(!MediaObjects::remote($path)||!is_file($root.DIRECTORY_SEPARATOR.$path))throw new \RuntimeException('Referenced remote media is missing from backup.');
   }
  }
  foreach([['articles','retained_translation'],['article_revisions','snapshot']] as [$table,$field]){
   foreach(DB::table($table)->whereNotNull($field)->select('id','website_id',$field)->lazyById(200) as $row){
    $data=json_decode($row->{$field},true,512,JSON_THROW_ON_ERROR);$path=$data['image_path']??null;
    if(is_string($path)&&str_starts_with($path,'sites/'.$row->website_id.'/objects/')&&(!MediaObjects::remote($path)||!is_file($root.DIRECTORY_SEPARATOR.$path)))throw new \RuntimeException('Referenced historical remote media is missing from backup.');
   }
  }
  return $count;
 }
 public function restore(string $directory,bool $execute):int{
  $root=realpath($directory);if(!$root||!is_dir($root))throw new \RuntimeException('Restore directory and destination bucket are required.');
  $count=0;
  $files=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS));
  foreach($files as $file){
   if(!$file->isFile()||$file->isLink())continue;
   $path=substr($file->getPathname(),strlen(rtrim($root,DIRECTORY_SEPARATOR))+1);
   if(!MediaObjects::remote($path))continue;
   preg_match('~^sites/([0-9]+)/~',$path,$m);$site=\App\Models\Website::findOrFail((int)$m[1]);$disk=app(\App\Tenancy\CurrentSite::class)->run($site,fn()=>MediaObjects::disk($path));
   if($disk->exists($path)){
    $in=$disk->readStream($path);
    try{$hash=hash_init('sha256');if(!is_resource($in)||hash_update_stream($hash,$in)!==$file->getSize()||!hash_equals(hash_file('sha256',$file->getPathname()),hash_final($hash)))throw new \RuntimeException('Restore conflict: an existing object differs.');}
    finally{if(is_resource($in))fclose($in);}
    continue;
   }
   if($execute){
    $in=fopen($file->getPathname(),'rb');
    try{if(!is_resource($in)||!$disk->put($path,$in))throw new \RuntimeException('Object restore write failed.');}
    finally{if(is_resource($in))fclose($in);}
   }
   $count++;
  }
  return $count;
 }
}
