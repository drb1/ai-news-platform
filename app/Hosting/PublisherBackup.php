<?php
namespace App\Hosting;
use App\Models\Website;
use Illuminate\Support\Facades\DB;
final class PublisherBackup{
 /** Operator-only; the source is a tenant snapshot, never the installation-wide DB dump. */
 public function upload(Website $site,string $name,$stream,int $bytes,string $sha,string $manifest):string{
  if($site->active||$site->remote_server_id||!is_resource($stream)||$bytes<1||!preg_match('/^tenant-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\.tar\.age$/D',$name)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!preg_match('/^[a-f0-9]{64}$/D',$manifest))throw new \RuntimeException('Inactive local publisher and valid encrypted archive metadata required.');
  $storage=app(PublisherStorage::class);$profile=$storage->active($site,'backup');if(!$profile)throw new \RuntimeException('Configure a publisher backup destination first.');
  $disk=$storage->disk($profile);$key='sites/'.$site->id.'/backups/'.$name;
  if(!$disk->exists($key)&&!$disk->put($key,$stream))throw new \RuntimeException('Backup upload failed.');
  if($disk->size($key)!==$bytes)throw new \RuntimeException('Backup size mismatch.');
  $in=$disk->readStream($key);
  try{$hash=hash_init('sha256');if(!is_resource($in)||hash_update_stream($hash,$in)!==$bytes||!hash_equals($sha,hash_final($hash)))throw new \RuntimeException('Backup digest mismatch; retain local archive.');}finally{if(is_resource($in))fclose($in);}
  DB::table('publisher_backup_records')->updateOrInsert(['website_id'=>$site->id,'object_key'=>$key],['profile_uuid'=>$profile->uuid,'bytes'=>$bytes,'sha256'=>$sha,'manifest_sha256'=>$manifest,'created_at'=>now(),'updated_at'=>now()]);
  return $key;
 }
 public function download(Website $site,int $record,$out):void{
  $r=DB::table('publisher_backup_records')->where('website_id',$site->id)->where('id',$record)->first();
  if(!$r||!is_resource($out))throw new \RuntimeException('Unknown backup record.');
  $storage=app(PublisherStorage::class);$disk=$storage->disk($storage->profile($site,'backup',$r->profile_uuid));$in=$disk->readStream($r->object_key);
  try{if(!is_resource($in)||stream_copy_to_stream($in,$out)!==(int)$r->bytes)throw new \RuntimeException('Backup download incomplete.');}finally{if(is_resource($in))fclose($in);}
 }
}
