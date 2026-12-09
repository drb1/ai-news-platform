<?php
namespace App\Editorial;

use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Support\Facades\{Storage,Cache,Log};
use Illuminate\Contracts\Cache\LockTimeoutException;

final class NewsImage{
 public const OPACITY=0.20;
 public const VERSION='center-alpha-v3';

 // Public news routes must never fall back to the original photograph if branding fails.
 // Originals remain in private storage for authorized editors.
 public function path(string $source):string{
  $disk=Storage::disk('local');
  $design=app(Design::class);
  $asset=$design->logo($design->current());
  abort_unless(MediaObjects::exists($source),404);
  $logoPath=$asset&&MediaObjects::exists($asset->path)?$asset->path:null;
  // Local originals use immutable upload names. Include size/mtime and logo/name to
  // invalidate replaced files; remote originals retain content-hash verification.
  $key=null;
  if(!MediaObjects::remote($source)&&(!$logoPath||!MediaObjects::remote($logoPath))){
   $signature=fn($p)=>[$p,$disk->size($p),$disk->lastModified($p)];
   $key='watermark-pointer:'.app(CurrentSite::class)->id().':'.hash('sha256',json_encode([$signature($source),$logoPath?$signature($logoPath):$design->current()['name'],self::VERSION],JSON_THROW_ON_ERROR));
   try{$target=Cache::get($key);}catch(\Throwable){$target=null;}
   if($target){if(is_string($target)&&str_starts_with($target,'sites/'.app(CurrentSite::class)->id().'/watermarked/')&&$disk->exists($target))return $target;}
  }
  $target=MediaObjects::withFile($source,function($full)use($asset,$design,$source,$disk,$logoPath){
   if($logoPath)return MediaObjects::withFile($logoPath,fn($logo)=>$this->branded($source,$full,$logo,$disk));
   return $this->branded($source,$full,$this->textMark($design->current()['name']),$disk);
  });
  if($key)try{Cache::put($key,$target,now()->addMinutes(5));}catch(\Throwable){}return $target;
 }
 private function branded(string $source,string $full,string $logo,$disk):string{
  abort_unless($logo&&is_file($logo),503,'A publisher logo is required for public news images.');
  $sourceHash=hash_file('sha256',$full);$logoHash=hash_file('sha256',$logo);
  abort_unless($sourceHash&&$logoHash,503,'Image processing unavailable.');
  $site=app(CurrentSite::class)->id();
  $key=hash('sha256',$source.'|'.$sourceHash.'|'.$logoHash.'|'.self::VERSION);
  $target='sites/'.$site.'/watermarked/'.$key.'.webp';
  if($disk->exists($target))return $target;
  abort_unless(extension_loaded('gd')&&function_exists('imagewebp'),503,'PHP GD with WebP is required for protected news images.');
  $lock=Cache::lock('watermark:'.$site.':'.$key,30);
  try{
   return $lock->block(5,function()use($disk,$target,$full,$logo){
    if($disk->exists($target))return $target;
    $bytes=self::render($full,$logo);
    $tmp=$target.'.'.\Illuminate\Support\Str::uuid().'.tmp';
    try{
     if(!$disk->put($tmp,$bytes)||!$disk->move($tmp,$target))throw new \RuntimeException('Cannot save branded image.');
    }finally{if($disk->exists($tmp))$disk->delete($tmp);}
    return $target;
   });
  }catch(\Throwable $e){
   Log::warning('Protected news image unavailable',['website_id'=>$site,'exception'=>get_class($e)]);
   abort(503,'Watermarked image temporarily unavailable.');
  }
 }

 private function textMark(string $name):string{
  // A site without a logo still receives its own protected image derivative.
  abort_unless(extension_loaded('gd'),503,'PHP GD required.');
  $disk=Storage::disk('local');$site=app(CurrentSite::class)->id();
  $text=mb_substr(\Illuminate\Support\Str::ascii($name),0,32);$text=preg_replace('/[^ -~]/','',$text)?:'Publisher';
  $key='sites/'.$site.'/watermarked/mark-'.hash('sha256',$text.'|text-v1').'.png';
  if(!$disk->exists($key)){
   $w=max(120,strlen($text)*9+24);$im=imagecreatetruecolor($w,48);imagealphablending($im,false);imagesavealpha($im,true);
   imagefill($im,0,0,imagecolorallocatealpha($im,0,0,0,32));imagestring($im,5,(int)(($w-strlen($text)*9)/2),16,$text,imagecolorallocate($im,255,255,255));
   ob_start();try{imagepng($im);$bytes=ob_get_contents();}finally{ob_end_clean();}
   abort_unless(is_string($bytes)&&$disk->put($key,$bytes),503,'Watermark unavailable.');
  }
  return $disk->path($key);
 }
 public static function render(string $source,string $logo):string{
  $info=@getimagesize($source);$logoInfo=@getimagesize($logo);
  if(!$info||!$logoInfo||$info[0]*$info[1]>30000000||$logoInfo[0]*$logoInfo[1]>10000000)throw new \RuntimeException('Invalid or oversized image.');
  $image=@imagecreatefromstring(file_get_contents($source));$mark=@imagecreatefromstring(file_get_contents($logo));
  if(!$image||!$mark)throw new \RuntimeException('Cannot decode image.');
  if(!imageistruecolor($image))imagepalettetotruecolor($image);
  if(!imageistruecolor($mark))imagepalettetotruecolor($mark);
  $w=imagesx($image);$h=imagesy($image);
  $ratio=min($w*.28/imagesx($mark),$h*.42/imagesy($mark),360/imagesx($mark),360/imagesy($mark));
  $mw=max(1,(int)round(imagesx($mark)*$ratio));$mh=max(1,(int)round(imagesy($mark)*$ratio));
  $overlay=imagecreatetruecolor($mw,$mh);
  imagealphablending($overlay,false);imagesavealpha($overlay,true);
  imagefill($overlay,0,0,imagecolorallocatealpha($overlay,0,0,0,127));
  imagecopyresampled($overlay,$mark,0,0,0,0,$mw,$mh,imagesx($mark),imagesy($mark));
  // Scale each pixel's own alpha to preserve transparent edges and make the whole logo subtle.
  for($y=0;$y<$mh;$y++){for($x=0;$x<$mw;$x++){
   $rgba=imagecolorat($overlay,$x,$y);$alpha=($rgba>>24)&127;
   $newAlpha=(int)round(127-(127-$alpha)*self::OPACITY);
   imagesetpixel($overlay,$x,$y,($newAlpha<<24)|($rgba&0xffffff));
  }}
  imagealphablending($image,true);imagesavealpha($image,true);
  imagecopy($image,$overlay,(int)floor(($w-$mw)/2),(int)floor(($h-$mh)/2),0,0,$mw,$mh);
  ob_start();
  try{$ok=imagewebp($image,null,90);$bytes=ob_get_contents();}finally{ob_end_clean();}
  if(!$ok||!is_string($bytes)||strlen($bytes)<12)throw new \RuntimeException('Cannot encode branded image.');
  return $bytes;
 }
}
