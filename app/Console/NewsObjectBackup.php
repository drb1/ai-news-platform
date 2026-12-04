<?php
namespace App\Console;

use App\Editorial\MediaObjects;
use Illuminate\Support\Facades\{DB,Storage};

final class NewsObjectBackup{
 public function required():bool{
  if(config('filesystems.news_media')==='s3'||config('filesystems.disks.news_objects.bucket'))return true;
  return DB::table('articles')->where('image_path','like','sites/%/objects/%')->exists()||DB::table('media_assets')->where('path','like','sites/%/objects/%')->exists();
 }
 public function backup(string $destination):int{
  $root=realpath($destination);if(!$root||!is_dir($root)||!is_writable($root))throw new \RuntimeException('Backup destination must be an existing writable private directory.');
  if(!$this->required())return 0;
  if(!config('filesystems.disks.news_objects.bucket'))throw new \RuntimeException('Remote media references exist but the object bucket is not configured.');
  $disk=Storage::disk('news_objects');$count=0;
  foreach($disk->getDriver()->listContents('sites',true) as $item){
   if(!$item->isFile()||!MediaObjects::remote($item->path()))continue;
   $path=$item->path();$target=$root.DIRECTORY_SEPARATOR.$path;
   $dir=dirname($target);
   if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new \RuntimeException('Cannot create object backup directory.');
   if(is_link($target)||file_exists($target))throw new \RuntimeException('Object backup destination is not empty.');
   $input=$disk->readStream($path);$output=fopen($target,'xb');
   try{if(!is_resource($input)||!is_resource($output)||stream_copy_to_stream($input,$output)!==$item->fileSize())throw new \RuntimeException('Incomplete object backup.');}
   finally{if(is_resource($input))fclose($input);if(is_resource($output))fclose($output);}
   $count++;
  }
  // A missing object is a failed backup, not an apparently successful archive.
  foreach([['articles','image_path'],['media_assets','path']] as [$table,$field]){
   foreach(DB::table($table)->where($field,'like','sites/%/objects/%')->select('id',$field)->lazyById(100) as $row){
    $path=$row->{$field};if(!MediaObjects::remote($path)||!is_file($root.DIRECTORY_SEPARATOR.$path))throw new \RuntimeException('Referenced remote media is missing from backup.');
   }
  }
  return $count;
 }
 public function restore(string $directory,bool $execute):int{
  $root=realpath($directory);if(!$root||!is_dir($root)||!config('filesystems.disks.news_objects.bucket'))throw new \RuntimeException('Restore directory and destination bucket are required.');
  $disk=Storage::disk('news_objects');$count=0;
  $files=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS));
  foreach($files as $file){
   if(!$file->isFile()||$file->isLink())continue;
   $path=substr($file->getPathname(),strlen(rtrim($root,DIRECTORY_SEPARATOR))+1);
   if(!MediaObjects::remote($path))continue;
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
