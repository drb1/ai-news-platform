<?php
namespace App\Console;
use Illuminate\Support\Facades\Storage;

final class BackupDestination{
 public function mode():string{
  $mode=config('filesystems.news_backup_destination','auto');
  if(!in_array($mode,['auto','local','s3'],true))throw new \RuntimeException('Invalid backup destination.');
  if($mode==='auto')$mode=(config('filesystems.disks.news_backups.bucket')||config('filesystems.news_media')==='s3')?'s3':'local';
  if($mode==='s3'){
   foreach(['bucket','key','secret','region'] as $field)if(!config('filesystems.disks.news_backups.'.$field))throw new \RuntimeException('Incomplete S3 backup configuration.');
  }
  return $mode;
 }
 public function upload(string $name,$stream,int $size,string $sha):string{
  if($this->mode()!=='s3')throw new \RuntimeException('S3 backup destination is not enabled.');
  if(!preg_match('/^news-[0-9]{8}T[0-9]{6}Z(?:-[a-f0-9]{16})?\.tar\.age$/D',$name)||$size<1||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!is_resource($stream))throw new \RuntimeException('Invalid encrypted archive metadata.');
  $key='backups/'.$name;$disk=Storage::disk('news_backups');
  // Unique backup names and the host lock prevent normal concurrent writes.
  if(!$disk->exists($key)){
   // Docker stdin is a pipe. S3 signing and retries need a seekable body.
   $temporary=null;
   try{
    if(!stream_get_meta_data($stream)['seekable']){
     $free=disk_free_space(sys_get_temp_dir());
     if($free===false||$free-$size<15*1024*1024*1024)throw new \RuntimeException('Insufficient temporary disk reserve for backup upload.');
     $temporary=tmpfile();
     if($temporary===false)throw new \RuntimeException('Cannot create temporary encrypted backup file.');
     if(stream_copy_to_stream($stream,$temporary,$size)!==$size||fread($stream,1)!=='')throw new \RuntimeException('Local archive size mismatch.');
     if(!rewind($temporary))throw new \RuntimeException('Cannot rewind temporary backup.');
     $hash=hash_init('sha256');
     if(hash_update_stream($hash,$temporary)!==$size||!hash_equals($sha,hash_final($hash)))throw new \RuntimeException('Local archive checksum mismatch.');
     if(!rewind($temporary))throw new \RuntimeException('Cannot rewind temporary backup.');
     $stream=$temporary;
    }
    if(!$disk->put($key,$stream))throw new \RuntimeException('Backup upload failed.');
   }finally{if(is_resource($temporary))fclose($temporary);}
  }
  if($disk->size($key)!==$size)throw new \RuntimeException('Remote backup size mismatch; local copy must be retained.');
  $input=$disk->readStream($key);
  try{
   $hash=hash_init('sha256');
   if(!is_resource($input)||hash_update_stream($hash,$input)!==$size||!hash_equals($sha,hash_final($hash)))throw new \RuntimeException('Remote backup checksum mismatch; local copy must be retained.');
  }finally{if(is_resource($input))fclose($input);}
  return $key;
 }
}
