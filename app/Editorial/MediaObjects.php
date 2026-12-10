<?php
namespace App\Editorial;

use App\Tenancy\CurrentSite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Stable path namespace distinguishes private remote originals from legacy local files. */
final class MediaObjects{
 public static function remote(string $path):bool{return preg_match('~^sites/[0-9]+/objects/(?:b-[a-f0-9-]{36}/)?[a-z0-9-]+/[A-Za-z0-9_.-]+$~D',$path)===1;}
 public static function owned(string $path):bool{
  $prefix='sites/'.app(CurrentSite::class)->id().'/';
  return str_starts_with($path,$prefix)&&preg_match('~^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)+$~D',$path)===1&&!preg_match('~(?:^|/)\.{1,2}(?:/|$)~',$path);
 }
 public static function disk(string $path){
  abort_unless(self::owned($path),404);
  if(str_starts_with($path,'sites/'.app(CurrentSite::class)->id().'/objects/'))abort_unless(self::remote($path),404);
  if(self::remote($path)){
   if(!str_starts_with($path,'sites/'.app(CurrentSite::class)->id().'/objects/'))throw new \LogicException('Cross-website media path.');
   if(preg_match('~^sites/[0-9]+/objects/b-([a-f0-9-]{36})/~D',$path,$m)){ $service=app(\App\Hosting\PublisherStorage::class);return $service->disk($service->profile(app(CurrentSite::class)->get(),'media',$m[1])); }
   return Storage::disk('news_objects');
  }
  return Storage::disk('local');
 }
 public static function exists(string $path):bool{return self::owned($path)&&self::disk($path)->exists($path);}
 public static function delete(string|array $paths):void{foreach((array)$paths as $path)NewsImageIndex::mutate($path,fn()=>self::disk($path)->delete($path));}
 public static function newPath(string $folder,string $filename):string{
  $root='sites/'.app(CurrentSite::class)->id().'/';
  $site=app(CurrentSite::class)->get();$mode=$site->publisher_profile['media_storage_mode']??'default';
  if($mode==='own'){$profile=app(\App\Hosting\PublisherStorage::class)->active($site,'media');if(!$profile)throw new \RuntimeException('Publisher storage profile is missing.');$root.='objects/b-'.$profile->uuid.'/';}
  elseif($mode==='default'&&config('filesystems.news_media')==='s3')$root.='objects/';
  return $root.$folder.'/'.$filename;
 }
 public static function put(string $path,mixed $bytes):void{
  $disk=self::disk($path);
  app(\App\Hosting\MediaQuota::class)->write(app(CurrentSite::class)->id(),$bytes,function()use($disk,$path,$bytes){NewsImageIndex::mutate($path,function()use($disk,$path,$bytes){if(!$disk->put($path,$bytes))throw new \RuntimeException('Media storage write failed.');});},self::remote($path));
 }
 public static function upload(UploadedFile $file,string $folder):string{
  $ext=match($file->getMimeType()){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif',default=>throw new \RuntimeException('Unsupported image.')};
  if($ext==='gif'){
   // Keep animation bytes intact; reject oversized canvases before storing.
   $info=@getimagesize($file->getRealPath());
   if(!$info||$info[2]!==IMAGETYPE_GIF||$info[0]<1||$info[1]<1||$info[0]>4096||$info[1]>4096)throw \Illuminate\Validation\ValidationException::withMessages(['image'=>'GIF dimensions must not exceed 4096 × 4096 pixels.']);
  }
  $path=self::newPath($folder,Str::uuid().'.'.$ext);$stream=fopen($file->getRealPath(),'rb');
  if(!$stream)throw new \RuntimeException('Cannot read uploaded image.');
  try{self::put($path,$stream);}finally{fclose($stream);}
  return $path;
 }
 // Keep private originals private. Only materialize a bounded temporary copy for GD.
 public static function withFile(string $path,callable $callback):mixed{
  $disk=self::disk($path);
  if(!self::remote($path))return $callback($disk->path($path));
  abort_unless($disk->exists($path),404);
  $size=$disk->size($path);abort_unless($size>0&&$size<=10*1024*1024,503,'Unsupported image size.');
  $temp=tempnam(sys_get_temp_dir(),'news-object-');if($temp===false)throw new \RuntimeException('Cannot create temporary image.');
  try{
   $in=$disk->readStream($path);$out=fopen($temp,'wb');
   try{if(!is_resource($in)||!is_resource($out)||stream_copy_to_stream($in,$out,10*1024*1024+1)!==$size)throw new \RuntimeException('Incomplete object read.');}
   finally{if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);}
   return $callback($temp);
  }finally{unlink($temp);}
 }
 public static function response(string $path,array $headers=[],bool $download=false){
  abort_unless(self::exists($path),404);
  $disk=self::disk($path);
  if(strtolower(pathinfo($path,PATHINFO_EXTENSION))==='gif')$headers['Content-Type']=$headers['Content-Type']??'image/gif';
  if($download)return $disk->download($path,null,$headers);
  if(!self::remote($path))return response()->file($disk->path($path),$headers);
  // Do not use public bucket URLs or signed original URLs in article pages.
  $headers['Content-Type']=$headers['Content-Type']??match(strtolower(pathinfo($path,PATHINFO_EXTENSION))){'jpg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif',default=>'application/octet-stream'};
  return $disk->response($path,null,$headers);
 }
}
