<?php
namespace App\Editorial;

use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Storage;

/** Persistent private derivative index, separate from the disposable framework cache. */
final class NewsImageIndex{
 private const ROOT='news-image-index';
 public static function ttl():int{return max(0,min(86400,(int)config('lnn.news_image_origin_ttl',21600)));}
 private static function root():string{return self::ROOT.'/'.app(CurrentSite::class)->id();}
 private static function revisionPath(string $path):string{return self::root().'/revisions/'.hash('sha256',$path).'.json';}
 private static function write(string $path,string $value):void{
  $disk=Storage::disk('local');$disk->makeDirectory(dirname($path));
  $file=$disk->path($path);$tmp=$file.'.'.bin2hex(random_bytes(8)).'.tmp';
  try{if(file_put_contents($tmp,$value)!==strlen($value)||!rename($tmp,$file))throw new \RuntimeException('Cannot save image index.');}
  finally{if(is_file($tmp))@unlink($tmp);}
 }
 /** Mark before and after managed remote mutations; a failed completion disables cache reuse. */
 public static function mutate(string $path,callable $operation):mixed{
  if(!MediaObjects::remote($path))return $operation();
  abort_unless(MediaObjects::owned($path),404);
  $revision=self::revisionPath($path);
  $disk=Storage::disk('local');$locks=self::root().'/locks';$disk->makeDirectory($locks);
  $lock=fopen($disk->path($locks.'/'.substr(hash('sha256',$path),0,2).'.lock'),'c');
  if(!$lock)throw new \RuntimeException('Cannot lock media mutation.');
  try{
   $until=microtime(true)+5;
   do{if($held=flock($lock,LOCK_EX|LOCK_NB))break;usleep(25000);}while(microtime(true)<$until);
   if(!$held)throw new \RuntimeException('Media mutation busy.');
   self::write($revision,'busy');
   try{return $operation();}
   finally{self::write($revision,bin2hex(random_bytes(16)));}
  }finally{fclose($lock);}
 }
 public static function signature(string $path):?array{
  if(!MediaObjects::owned($path))return null;
  $disk=Storage::disk('local');
  if(!MediaObjects::remote($path)){
   if(!$disk->exists($path))return null;
   return [$path,$disk->size($path),$disk->lastModified($path)];
  }
  $revision=self::revisionPath($path);
  $value=$disk->exists($revision)?$disk->get($revision):'initial';
  if($value!=='initial'&&!preg_match('/^[a-f0-9]{32}$/D',$value))return null;
  return [$path,$value];
 }
 public static function key(string $source,?string $logo,string $name,string $version):?string{
  if(!self::ttl())return null;
  try{
   $sourceSig=self::signature($source);$logoSig=$logo?self::signature($logo):[$name];
   if(!$sourceSig||!$logoSig)return null;
   return hash('sha256',json_encode([$sourceSig,$logoSig,$version],JSON_THROW_ON_ERROR));
  }catch(\Throwable){return null;}
 }
 private static function pointer(string $key):string{return self::root().'/pointers/'.$key.'.json';}
 private static function validTarget(string $target):bool{
  return preg_match('~^sites/'.app(CurrentSite::class)->id().'/watermarked/[a-f0-9]{64}\\.webp$~D',$target)===1;
 }
 public static function read(?string $key):?string{
  if(!$key||!self::ttl())return null;
  try{
   $disk=Storage::disk('local');$pointer=self::pointer($key);
   if(!$disk->exists($pointer)||$disk->lastModified($pointer)<time()-self::ttl())return null;
   $target=$disk->get($pointer);
   if(!self::validTarget($target)||!$disk->exists($target)||!is_readable($disk->path($target)))return null;
   self::touch($target);return $target;
  }catch(\Throwable){return null;}
 }
 public static function remember(?string $key,string $target):void{
  if(!$key||!self::validTarget($target))return;
  try{self::write(self::pointer($key),$target);}catch(\Throwable){/* Rendering remains available if indexing fails. */}
 }
 public static function touch(string $target):void{
  if(!self::validTarget($target))return;
  $file=Storage::disk('local')->path($target);
  if(is_file($file)&&filemtime($file)<time()-3600)@touch($file);
 }
 /** Delete only generated hashes and expired index pointers, never revisions or originals. */
 public static function prune(bool $execute=false):array{
  $disk=Storage::disk('local');$days=max(7,min(365,(int)config('lnn.news_image_retention_days',30)));
  $cutoff=time()-$days*86400;$count=0;$bytes=0;
  foreach(['sites'=>'watermarked',self::ROOT=>'pointers'] as $root=>$folder){
   $base=$disk->path($root);if(!is_dir($base)||is_link($base))continue;
   foreach(new \DirectoryIterator($base) as $site){
    if($site->isDot()||$site->isLink()||!$site->isDir()||!ctype_digit($site->getFilename()))continue;
    $dir=$site->getPathname().'/'.$folder;if(!is_dir($dir)||is_link($dir))continue;
    foreach(new \DirectoryIterator($dir) as $file){
     if($file->isDot()||$file->isLink()||!$file->isFile())continue;
     $pattern=$folder==='watermarked'?'/^[a-f0-9]{64}\\.webp$/D':'/^[a-f0-9]{64}\\.json$/D';
     if(!preg_match($pattern,$file->getFilename())||$file->getMTime()>=$cutoff)continue;
     $size=$file->getSize();if($execute&&!@unlink($file->getPathname()))continue;
     $count++;$bytes+=$size;
    }
   }
  }
  return ['execute'=>$execute,'retention_days'=>$days,'files'=>$count,'bytes'=>$bytes];
 }
}
