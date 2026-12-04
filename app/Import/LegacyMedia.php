<?php
namespace App\Import;

/** Resolve only original files or derivatives declared by the exact WP attachment.
 * No remote requests, guessed basename matches, or traversal outside the uploads mount. */
final class LegacyMedia{
 public static function candidates(string $original,mixed $raw):array{
  if(!is_string($raw)||strlen($raw)>262144||!str_starts_with($raw,'a:'))return [];
  $meta=@unserialize($raw,['allowed_classes'=>false,'max_depth'=>8]);
  if(!is_array($meta)||($meta['file']??null)!==$original||!is_array($meta['sizes']??null))return [];
  $sizes=[];
  foreach($meta['sizes'] as $size){
   if(!is_array($size)||!is_string($size['file']??null)||!preg_match('~^[^/\\\\\x00-\x1f]+\.(?:jpe?g|png|webp|gif|bmp)$~iD',$size['file'])||!is_numeric($size['width']??null)||!is_numeric($size['height']??null))continue;
   $w=(int)$size['width'];$h=(int)$size['height'];if($w<1||$h<1||$w>12000||$h>12000||$w*$h>30000000)continue;
   $sizes[(dirname($original)==='.'?'':dirname($original).'/').$size['file']]=$w*$h;
  }
  arsort($sizes);return array_slice(array_keys($sizes),0,30);
 }
 public static function file(string $root,string $path):?string{
  $file=realpath($root.DIRECTORY_SEPARATOR.$path);
  if(!$file||!str_starts_with($file,rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)||!is_file($file)||!is_readable($file))return null;
  $size=filesize($file);return $size>0&&$size<=10*1024*1024?$file:null;
 }
 public static function resolve(string $root,string $original,array $candidates=[]):?array{
  foreach(array_unique(array_merge([$original],$candidates)) as $path){
   $file=self::file($root,$path);if(!$file)continue;
   $info=@getimagesize($file);if(!$info||$info[0]<1||$info[1]<1||$info[0]>12000||$info[1]>12000||$info[0]*$info[1]>30000000)continue;
   if(!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP,IMAGETYPE_GIF,IMAGETYPE_BMP],true))continue;
   $bytes=file_get_contents($file);$image=is_string($bytes)?@imagecreatefromstring($bytes):false;unset($bytes);
   if(!$image)continue;
   $converted=in_array($info[2],[IMAGETYPE_GIF,IMAGETYPE_BMP],true);$png=null;
   if($converted){imagealphablending($image,false);imagesavealpha($image,true);ob_start();try{$ok=imagepng($image);$png=ob_get_contents();}finally{ob_end_clean();}if(!$ok||!is_string($png)||strlen($png)>10*1024*1024){unset($image);continue;}}
   unset($image);
   return ['file'=>$file,'path'=>$path,'png'=>$png,'converted'=>$converted,'gif'=>$info[2]===IMAGETYPE_GIF];
  }
  return null;
 }
}
