<?php
namespace App\Editorial;

use App\Models\{Article,MediaAsset};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Support\Facades\{Storage,Log};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** A crawler-friendly preview, independent of the reader's WebP/CDN delivery. */
final class ArticleSocialPreview
{
 public const WIDTH=1200;
 public const HEIGHT=630;
 private const VERSION='social-jpeg-v1';

 private static function absolute(string $path):string{
  $site=app(CurrentSite::class)->get();
  $secure=app()->environment('production')||config('lnn.force_https')||request()->isSecure();
  $host=(string)$site->domain;
  // Keep local development/test ports without leaking an internal proxy port
  // or the platform APP_URL into public production article URLs.
  if(!app()->environment('production')&&request()->getHost()===$host)$host=request()->getHttpHost();
  return ($secure?'https':'http').'://'.$host.$path;
 }
 public static function articleUrl(Article $article,bool $english):string{
  return self::absolute($article->publicUrl($english,false));
 }
 public static function imageUrl(Article $article,bool $english):string{
  $revision=substr(hash('sha256',self::VERSION.'|'.CentralMedia::revision($article,$english)),0,24);
  return self::absolute(route('article.shareImage',['article'=>$article->slug,'edition'=>$english?'en':'ne','v'=>$revision],false));
 }

 public function response(Article $article,bool $english){
  abort_unless(extension_loaded('gd')&&function_exists('imagejpeg')&&function_exists('imagecreatefromwebp'),503,'Social image preparation unavailable.');
  $design=app(Design::class);$settings=$design->current();
  $source=$this->articleImage($article,$english);
  $canvas=imagecreatetruecolor(self::WIDTH,self::HEIGHT);
  $background=$source? '#142539':Design::color($settings['header'],'#142539');
  $rgb=array_map(fn($i)=>hexdec(substr($background,$i,2)),[1,3,5]);
  imagefill($canvas,0,0,imagecolorallocate($canvas,...$rgb));
  if($source){
   $this->contain($canvas,$source,self::WIDTH,self::HEIGHT);
  }else{
   // No article photograph is available: use only this publisher's branding.
   $logo=$design->logo($settings);
   if($logo&&MediaObjects::owned($logo->path)){
    try{$source=MediaObjects::withFile($logo->path,fn($file)=>$this->decode($file));}
    catch(\Throwable $e){Log::warning('Social preview logo unavailable',['website_id'=>app(CurrentSite::class)->id(),'exception'=>$e::class]);}
   }
   if($source)$this->contain($canvas,$source,800,500);
   else{
    $name=mb_substr(\Illuminate\Support\Str::ascii($settings['name']),0,60);
    $name=preg_replace('/[^ -~]/','',$name)?:'News';
    $mark=imagecreatetruecolor(max(1,strlen($name)*imagefontwidth(5)),imagefontheight(5)+4);
    imagefill($mark,0,0,imagecolorallocate($mark,...$rgb));
    $ink=Design::ink($background)==='#ffffff'?255:0;
    imagestring($mark,5,0,2,$name,imagecolorallocate($mark,$ink,$ink,$ink));
    $this->contain($canvas,$mark,1000,180);
   }
  }
  ob_start();
  try{$ok=imagejpeg($canvas,null,85);$bytes=ob_get_contents();}
  finally{ob_end_clean();}
  abort_unless($ok&&is_string($bytes)&&strlen($bytes)>2,503,'Social image preparation unavailable.');
  // No shared HTML or private originals. Recheck live publication and edition
  // access on every request, even when the client sends an ETag.
  $response=response($bytes,200,['Content-Type'=>'image/jpeg','Cache-Control'=>'public, no-cache','X-Content-Type-Options'=>'nosniff']);
  $response->setEtag(hash('sha256',$bytes));
  $response->isNotModified(request());
  return $response;
 }

 private function articleImage(Article $article,bool $english):?\GdImage{
  $featured=$article->editionImage($english);
  if($featured&&($image=$this->protectedImage($featured)))return $image;
  $ids=array_values(array_unique(array_filter(array_map('intval',array_column($article->editionImages($english),'asset_id')))));
  if($ids){
   $assets=MediaAsset::images()->whereIn('id',$ids)->get()->keyBy('id');
   foreach($ids as $id)if(($asset=$assets->get($id))&&($image=$this->protectedImage($asset->path)))return $image;
  }
  return null;
 }

 private function protectedImage(string $path):?\GdImage{
  if(!MediaObjects::owned($path))return null;
  try{
   $file=Storage::disk('local')->path(app(NewsImage::class)->path($path,1280));
   $image=$this->decode($file);
   abort_unless($image,503,'Social image preparation unavailable.');
   return $image;
  }catch(HttpExceptionInterface $e){
   if($e->getStatusCode()===404)return null;
   throw $e;
  }
 }
 private function decode(string $file):?\GdImage{
  $info=@getimagesize($file);
  if(!$info||$info[0]<1||$info[1]<1||$info[0]*$info[1]>30000000)return null;
  $bytes=@file_get_contents($file);
  return is_string($bytes)?(@imagecreatefromstring($bytes)?:null):null;
 }
 private function contain(\GdImage $canvas,\GdImage $image,int $maxWidth,int $maxHeight):void{
  $ratio=min($maxWidth/imagesx($image),$maxHeight/imagesy($image));
  $w=max(1,(int)round(imagesx($image)*$ratio));$h=max(1,(int)round(imagesy($image)*$ratio));
  imagecopyresampled($canvas,$image,(int)((self::WIDTH-$w)/2),(int)((self::HEIGHT-$h)/2),0,0,$w,$h,imagesx($image),imagesy($image));
 }
}
