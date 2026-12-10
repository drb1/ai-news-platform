<?php
namespace App\Editorial;

use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Support\Facades\{Storage,Cache,Log};
use Illuminate\Contracts\Cache\LockTimeoutException;

final class NewsImage{
 public const OPACITY=0.20;
 public const VERSION='center-alpha-v3';
 public const WIDTHS=[320,640,960,1280];
 public static function requestedWidth():?int{
  if(!config('lnn.responsive_news_images',false)||!request()->has('w'))return null;
  $width=request()->query('w');
  abort_unless(is_string($width)&&in_array($width,array_map('strval',self::WIDTHS),true),404);
  return (int)$width;
 }
 public static function srcset(string $url):string{
  if(!config('lnn.responsive_news_images',false))return '';
  return implode(', ',array_map(fn($w)=>$url.(str_contains($url,'?')?'&':'?').'w='.$w.' '.$w.'w',self::WIDTHS));
 }

 // Public news routes must never fall back to the original photograph if branding fails.
 // Originals remain in private storage for authorized editors.
 public function path(string $source,?int $width=null):string{
  if($width!==null&&!in_array($width,self::WIDTHS,true))throw new \InvalidArgumentException('Unsupported image width.');
  $version=self::VERSION.($width===null?'':'|responsive-v2-'.$width);
  $disk=Storage::disk('local');
  $design=app(Design::class);
  $settings=$design->current();$asset=$design->logo($settings);
  abort_unless(MediaObjects::owned($source),404);
  $expectedLogo=$asset?->path;
  if($expectedLogo)abort_unless(MediaObjects::owned($expectedLogo),404);
  $key=NewsImageIndex::key($source,$expectedLogo,$settings['name'],$version);
  if($target=NewsImageIndex::read($key)){
   request()->attributes->set('news.image.cache','HIT');
   return $target;
  }
  $generate=function()use($source,$disk,$expectedLogo,$settings,$width,$version,$key){
   // Another request may have generated the same derivative while we waited.
   if($target=NewsImageIndex::read($key)){
    request()->attributes->set('news.image.cache','HIT');
    return $target;
   }
   request()->attributes->set('news.image.cache','MISS');
   // Only cold requests consult the private original or publisher logo.
   if(!MediaObjects::remote($source))abort_unless(MediaObjects::exists($source),404);
   $logoPath=$expectedLogo&&MediaObjects::exists($expectedLogo)?$expectedLogo:null;
   $target=MediaObjects::withFile($source,function($full)use($settings,$source,$disk,$logoPath,$width,$version){
    if($logoPath)return MediaObjects::withFile($logoPath,fn($logo)=>$this->branded($source,$full,$logo,$disk,$width,$version));
    return $this->branded($source,$full,$this->textMark($settings['name']),$disk,$width,$version);
   });
   // Never cache a text fallback under the identity of a missing configured logo.
   if($logoPath===$expectedLogo&&$key===NewsImageIndex::key($source,$expectedLogo,$settings['name'],$version))NewsImageIndex::remember($key,$target);
   NewsImageIndex::touch($target);return $target;
  };
  if(!$key)return $generate();
  try{return Cache::lock('news-image-index:'.app(CurrentSite::class)->id().':'.$key,180)->block(5,$generate);}
  catch(LockTimeoutException){abort(503,'Image preparation temporarily busy.',['Retry-After'=>'5','Cache-Control'=>'private, no-store']);}
 }
 private function branded(string $source,string $full,string $logo,$disk,?int $width,string $version):string{
  abort_unless($logo&&is_file($logo),503,'A publisher logo is required for public news images.');
  $sourceHash=hash_file('sha256',$full);$logoHash=hash_file('sha256',$logo);
  abort_unless($sourceHash&&$logoHash,503,'Image processing unavailable.');
  $site=app(CurrentSite::class)->id();
  $key=hash('sha256',$source.'|'.$sourceHash.'|'.$logoHash.'|'.$version);
  $target='sites/'.$site.'/watermarked/'.$key.'.webp';
  if($disk->exists($target))return $target;
  abort_unless(extension_loaded('gd')&&function_exists('imagewebp'),503,'PHP GD with WebP is required for protected news images.');
  $lock=Cache::lock('watermark:'.$site.':'.$key,30);
  try{
   return $lock->block(5,function()use($disk,$target,$full,$logo,$width){
    if($disk->exists($target))return $target;
    $bytes=self::render($full,$logo,$width);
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
 public static function render(string $source,string $logo,?int $width=null):string{
  if($width!==null&&!in_array($width,self::WIDTHS,true))throw new \InvalidArgumentException('Unsupported image width.');
  $info=@getimagesize($source);$logoInfo=@getimagesize($logo);
  if(!$info||!$logoInfo||$info[0]*$info[1]>30000000||$logoInfo[0]*$logoInfo[1]>10000000)throw new \RuntimeException('Invalid or oversized image.');
  $image=@imagecreatefromstring(file_get_contents($source));$mark=@imagecreatefromstring(file_get_contents($logo));
  if(!$image||!$mark)throw new \RuntimeException('Cannot decode image.');
  if(!imageistruecolor($image))imagepalettetotruecolor($image);
  if(!imageistruecolor($mark))imagepalettetotruecolor($mark);
  $w=imagesx($image);$h=imagesy($image);
  if($width!==null&&$w>$width){
   $height=max(1,(int)round($h*$width/$w));
   $resized=imagecreatetruecolor($width,$height);
   imagealphablending($resized,false);imagesavealpha($resized,true);
   imagefill($resized,0,0,imagecolorallocatealpha($resized,0,0,0,127));
   if(!imagecopyresampled($resized,$image,0,0,0,0,$width,$height,$w,$h))throw new \RuntimeException('Cannot resize branded image.');
   $image=$resized;$w=$width;$h=$height;
  }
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
  try{$ok=imagewebp($image,null,$width===null?90:($width<=640?72:76));$bytes=ob_get_contents();}finally{ob_end_clean();}
  if(!$ok||!is_string($bytes)||strlen($bytes)<12)throw new \RuntimeException('Cannot encode branded image.');
  return $bytes;
 }
}
