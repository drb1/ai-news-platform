<?php
namespace App\Editorial;
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Support\Facades\{Storage,Cache,Log};
final class NewsImage{
 // Keep source photographs intact. Generate one immutable branded derivative per source/logo revision.
 public function path(string $source):string{
  $disk=Storage::disk('local');$design=app(Design::class);
  $logo=$design->founder()?public_path('images/lnn-round-logo.webp'):null;
  if(!$logo){$asset=$design->logo($design->current());if($asset&&$disk->exists($asset->path))$logo=$disk->path($asset->path);}
  if(!$logo||!is_file($logo)||!extension_loaded('gd')||!function_exists('imagewebp'))return $source;
  $full=$disk->path($source);$info=@getimagesize($full);if(!$info||$info[0]*$info[1]>30000000)return $source;
  $key=hash('sha256',$source.'|'.hash_file('sha256',$full).'|'.hash_file('sha256',$logo).'|v1');
  $target='sites/'.app(CurrentSite::class)->id().'/watermarked/'.$key.'.webp';
  if($disk->exists($target))return $target;
  $lock=Cache::lock('watermark:'.$key,20);if(!$lock->get())return $source;
  try{
   if($disk->exists($target))return $target;
   $image=@imagecreatefromstring(file_get_contents($full));$mark=@imagecreatefromstring(file_get_contents($logo));if(!$image||!$mark)return $source;
   $w=imagesx($image);$h=imagesy($image);$mw=max(1,min((int)round($w*.15),(int)round($h*.25),180));$mh=max(1,(int)round($mw*imagesy($mark)/imagesx($mark)));
   $pad=max(2,(int)round(min($w,$h)*.025));imagealphablending($image,true);
   imagecopyresampled($image,$mark,max(0,$w-$mw-$pad),max(0,$h-$mh-$pad),0,0,$mw,$mh,imagesx($mark),imagesy($mark));
   ob_start();$ok=imagewebp($image,null,88);$bytes=ob_get_clean();if($ok&&$bytes&&$disk->put($target,$bytes))return $target;
   return $source;
  }catch(\Throwable $e){Log::warning('News watermark failed',['website_id'=>app(CurrentSite::class)->id(),'exception'=>get_class($e)]);return $source;}finally{$lock->release();}
 }
}