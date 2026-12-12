<?php
namespace App\Editorial;

use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Private, disposable, unwatermarked previews; originals never modified. */
final class AdminImagePreview{
 public const WIDTHS=[160,360,640];
 private const ROOT='admin-preview-cache';
 private const VERSION='v1';
 public static function requestedWidth():?int{
  if(!request()->has('preview'))return null;
  $width=request()->query('preview');
  abort_unless(is_string($width)&&in_array($width,array_map('strval',self::WIDTHS),true),404);
  return (int)$width;
 }
 public function response(string $source,int $width):Response{
  abort_unless(in_array($width,self::WIDTHS,true)&&MediaObjects::owned($source),404);
  $disk=MediaObjects::disk($source);
  abort_unless($disk->exists($source),404);
  $size=$disk->size($source);$modified=$disk->lastModified($source);
  abort_unless($size>0&&$size<=10*1024*1024,404);
  $site=app(CurrentSite::class)->id();
  $key=hash('sha256',json_encode([self::VERSION,$site,$source,$size,$modified,$width],JSON_THROW_ON_ERROR));
  $local=Storage::disk('local');$target=self::ROOT.'/'.$site.'/'.$key.'.webp';
  try{
   if(!$local->exists($target)||!is_readable($local->path($target)))$this->generate($source,$width,$target);
   if(!is_readable($local->path($target)))throw new \RuntimeException('Preview cache unreadable.');
  }catch(\Throwable $e){
   \Illuminate\Support\Facades\Log::warning('Admin preview generation failed',['website_id'=>$site,'exception'=>get_class($e),'reason'=>$e instanceof \RuntimeException&&in_array($e->getMessage(),['Preview storage unavailable.','Preview encoder busy.','Preview write failed.','Preview cache unreadable.','Insufficient preview memory.','Unsupported preview source.','Preview encoder unavailable.','Invalid image.','Preview resize failed.','Preview encoding failed.'],true)?$e->getMessage():'Check preview storage permissions and encoder availability.']);
   // This is an authenticated admin endpoint, not a public watermarked route.
   // Keep the image visible if derivative generation is temporarily unavailable.
   $response=MediaObjects::response($source,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Vary'=>'Cookie','X-Admin-Preview'=>'original-fallback']);
   $response->setPrivate();$response->headers->addCacheControlDirective('no-store');return $response;
  }
  // Every conditional request passes the controller's existing authorization first.
  $response=response()->file($local->path($target),['Content-Type'=>'image/webp','Cache-Control'=>'private, no-cache, max-age=0, must-revalidate','X-Content-Type-Options'=>'nosniff','Vary'=>'Cookie']);
  $response->setPrivate();
  $response->setEtag($key);$response->isNotModified(request());return $response;
 }
 private function generate(string $source,int $width,string $target):void{
  $disk=Storage::disk('local');$disk->makeDirectory(self::ROOT);
  $root=$disk->path(self::ROOT);
  if(!is_writable($root))throw new \RuntimeException('Preview cache unreadable.');
  if(disk_free_space($root)<512*1024*1024)throw new \RuntimeException('Preview storage unavailable.');
  // Two shared local conversion slots, bounded wait, no queued encoder work.
  $lock=null;$until=microtime(true)+2;
  do{
   for($i=0;$i<2;$i++){
    $fp=@fopen($root.'/.encoder-'.$i.'.lock','c');
    if(!$fp)continue;
    if(flock($fp,LOCK_EX|LOCK_NB)){$lock=$fp;break;}
    fclose($fp);
   }
   if($lock)break;
   usleep(40000);
  }while(microtime(true)<$until);
  if(!$lock)throw new \RuntimeException('Preview encoder busy.');
  try{
   if($disk->exists($target)&&is_readable($disk->path($target)))return;
   $bytes=MediaObjects::withFile($source,fn($file)=>self::render($file,$width));
   $disk->makeDirectory(dirname($target));
   $tmp=$disk->path($target).'.'.bin2hex(random_bytes(8)).'.tmp';
   try{
    if(file_put_contents($tmp,$bytes)!==strlen($bytes)||!rename($tmp,$disk->path($target)))throw new \RuntimeException('Preview write failed.');
   }finally{if(is_file($tmp))unlink($tmp);}
  }finally{fclose($lock);}
 }
 public static function render(string $source,int $width):string{
  if(!in_array($width,self::WIDTHS,true)||!extension_loaded('gd')||!function_exists('imagewebp'))throw new \RuntimeException('Preview encoder unavailable.');
  $info=@getimagesize($source);
  if(!$info||$info[0]<1||$info[1]<1||$info[0]*$info[1]>12000000||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP,IMAGETYPE_GIF],true)||filesize($source)>10*1024*1024)throw new \RuntimeException('Unsupported preview source.');
  // Keep decode within a conservative memory budget. GIF previews intentionally use the first frame.
  $limit=ini_get('memory_limit');$limitBytes=$limit==='-1'?PHP_INT_MAX:(int)$limit*match(strtolower(substr($limit,-1))){'g'=>1073741824,'m'=>1048576,'k'=>1024,default=>1};
  if(memory_get_usage(true)+$info[0]*$info[1]*8+24*1024*1024>$limitBytes)throw new \RuntimeException('Insufficient preview memory.');
  $image=@imagecreatefromstring(file_get_contents($source));if(!$image)throw new \RuntimeException('Invalid image.');
  // Bound both dimensions, preserving aspect ratio (including portrait images).
  $ratio=min(1,$width/max(imagesx($image),imagesy($image)));
  $w=max(1,(int)round(imagesx($image)*$ratio));$h=max(1,(int)round(imagesy($image)*$ratio));
  $out=imagecreatetruecolor($w,$h);imagealphablending($out,false);imagesavealpha($out,true);
  imagefill($out,0,0,imagecolorallocatealpha($out,0,0,0,127));
  if(!imagecopyresampled($out,$image,0,0,0,0,$w,$h,imagesx($image),imagesy($image)))throw new \RuntimeException('Preview resize failed.');
  ob_start();try{$ok=imagewebp($out,null,72);$bytes=ob_get_contents();}finally{ob_end_clean();}
  if(!$ok||!is_string($bytes)||strlen($bytes)<12||strlen($bytes)>512*1024)throw new \RuntimeException('Preview encoding failed.');
  return $bytes;
 }
 /** Only disposable previews and abandoned temp files; never traverse original media. */
 public function prune():int{
  $root=Storage::disk('local')->path(self::ROOT);if(!is_dir($root))return 0;
  $count=0;$cutoff=time()-14*86400;
  foreach(new \DirectoryIterator($root) as $site){
   if($site->isDot()||$site->isLink()||!$site->isDir()||!ctype_digit($site->getFilename()))continue;
   foreach(new \DirectoryIterator($site->getPathname()) as $file){
    if($file->isDot()||$file->isLink()||!$file->isFile()||!preg_match('/^[a-f0-9]{64}\.webp(?:\.[a-f0-9]{16}\.tmp)?$/D',$file->getFilename()))continue;
    if($file->getMTime()<$cutoff&&@unlink($file->getPathname()))$count++;
   }
  }
  return $count;
 }
}
