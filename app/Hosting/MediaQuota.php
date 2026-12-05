<?php
namespace App\Hosting;

use App\Models\Website;
use App\Services\StorageInventory;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Single shared-filesystem deployment: serialize original media writes, fail closed on incomplete inventory. */
final class MediaQuota{
 public function write(int $siteId,mixed $bytes,callable $writer):void{
  $site=Website::findOrFail($siteId);
  if(!isset($site->publisher_profile['storage_hard_gib'])){$writer();return;}
  $disk=Storage::disk('local');$disk->makeDirectory('quota-locks');
  $fp=fopen($disk->path('quota-locks/'.$siteId.'.lock'),'c');
  if(!$fp)throw new RuntimeException('Storage quota lock unavailable.');
  try{
   if(!flock($fp,LOCK_EX|LOCK_NB))throw new RuntimeException('Another media write is in progress. Retry shortly.');
   $site=Website::findOrFail($siteId);$limit=$site->publisher_profile['storage_hard_gib']??null;
   if($limit===null){$writer();return;}
   if(is_string($bytes))$size=strlen($bytes);
   elseif(is_resource($bytes)){
    $stat=fstat($bytes);$offset=ftell($bytes);
    if(!$stat||$offset===false||!stream_get_meta_data($bytes)['seekable']||($stat['mode']&0170000)!==0100000||$stat['size']<$offset)throw new RuntimeException('Quota requires a sized regular-file stream.');
    $size=$stat['size']-$offset;
   }else throw new RuntimeException('Quota requires sized media data.');
   $snapshot=app(StorageInventory::class)->scan($site);
   if(!$snapshot['local']['complete']||!in_array($snapshot['remote']['status'],['complete','not_configured'],true))throw new RuntimeException('Storage inventory incomplete; media write blocked until it can be measured.');
   // Transient imports and generated watermark cache are excluded from the original-media quota.
   $local=$snapshot['local']['bytes']-($snapshot['local']['groups']['watermarked']['bytes']??0)-($snapshot['local']['groups']['imports']['bytes']??0);
   $used=$local+$snapshot['remote']['bytes'];
   if($used+$size>$limit*1073741824)throw new RuntimeException('Publisher original media storage quota exceeded.');
   $writer();
   // Inventory before the write is now stale; refresh via the normal scheduler.
   app(StorageInventory::class)->request($siteId);
  }finally{flock($fp,LOCK_UN);fclose($fp);}
 }
}
