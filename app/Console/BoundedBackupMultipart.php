<?php
namespace App\Console;

use RuntimeException;

/** Upload a non-seekable encrypted archive with at most one seekable part on disk.
 * Complete the remote object only after the exact input length and digest agree.
 */
final class BoundedBackupMultipart
{
 public const PART_BYTES=64*1024*1024;
 public const RESERVE_BYTES=15*1024*1024*1024;
 public const MAX_BYTES=5*1024*1024*1024*1024;

 public function upload(object $client,string $bucket,string $key,$stream,int $size,string $sha,int $minimumPart=self::PART_BYTES):void
 {
  if(!is_resource($stream)||$size<1||$size>self::MAX_BYTES||!preg_match('/^[a-f0-9]{64}$/D',$sha)
   ||$minimumPart<5*1024*1024||$minimumPart>5*1024*1024*1024)throw new RuntimeException('Invalid multipart archive metadata.');
  // All non-final parts are equal-sized; keep within the S3 10,000 part limit.
  $partBytes=max($minimumPart,(int)(ceil($size/(10000*1048576))*1048576));
  $free=disk_free_space(sys_get_temp_dir());
  if($free===false||$free-min($partBytes,$size)<self::RESERVE_BYTES)
   throw new RuntimeException('Insufficient temporary disk reserve for backup upload.');
  $result=$client->createMultipartUpload(['Bucket'=>$bucket,'Key'=>$key,'ContentType'=>'application/octet-stream']);
  $id=$result['UploadId']??null;
  if(!is_string($id)||$id==='')throw new RuntimeException('Multipart upload ID missing.');
  $completed=false;$hash=hash_init('sha256');$parts=[];$remaining=$size;
  try{
   for($number=1;$remaining>0;$number++){
    $length=min($remaining,$partBytes);
    $free=disk_free_space(sys_get_temp_dir());
    if($free===false||$free-$length<self::RESERVE_BYTES)throw new RuntimeException('Insufficient temporary disk reserve for backup upload.');
    $part=tmpfile();
    if($part===false)throw new RuntimeException('Cannot create encrypted upload part.');
    try{
     if(stream_copy_to_stream($stream,$part,$length)!==$length)throw new RuntimeException('Local archive size mismatch.');
     if(!rewind($part)||hash_update_stream($hash,$part)!==$length||!rewind($part))throw new RuntimeException('Cannot verify encrypted upload part.');
     $result=$client->uploadPart(['Bucket'=>$bucket,'Key'=>$key,'UploadId'=>$id,'PartNumber'=>$number,'Body'=>$part,'ContentLength'=>$length]);
     $etag=$result['ETag']??null;
     if(!is_string($etag)||$etag==='')throw new RuntimeException('Multipart part acknowledgement missing.');
     $parts[]=['PartNumber'=>$number,'ETag'=>$etag];$remaining-=$length;
    }finally{if(is_resource($part))fclose($part);}
   }
   if(fread($stream,1)!=='')throw new RuntimeException('Local archive size mismatch.');
   if(!hash_equals($sha,hash_final($hash)))throw new RuntimeException('Local archive checksum mismatch.');
   $client->completeMultipartUpload(['Bucket'=>$bucket,'Key'=>$key,'UploadId'=>$id,'MultipartUpload'=>['Parts'=>$parts]]);
   $completed=true;
  }finally{
   if(!$completed){
    // An ambiguous completion is still a failure to the caller; the local file is retained.
    try{$client->abortMultipartUpload(['Bucket'=>$bucket,'Key'=>$key,'UploadId'=>$id]);}
    catch(\Throwable){\Illuminate\Support\Facades\Log::warning('Backup multipart abort not confirmed; inspect incomplete provider uploads.');}
   }
  }
 }
}
