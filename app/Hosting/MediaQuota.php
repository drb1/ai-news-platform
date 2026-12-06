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
   // Brief bounded wait absorbs ordinary simultaneous uploads; never queue indefinitely.
   $until=microtime(true)+2;
   while(!flock($fp,LOCK_EX|LOCK_NB)){if(microtime(true)>=$until)throw new RuntimeException('Another media write is in progress. Retry shortly.');usleep(50000);}
   $site=Website::findOrFail($siteId);$limit=$site->publisher_profile['storage_hard_gib']??null;
   if($limit===null){$writer();return;}
   if(is_string($bytes))$size=strlen($bytes);
   elseif(is_resource($bytes)){
    $stat=fstat($bytes);$offset=ftell($bytes);
    if(!$stat||$offset===false||!stream_get_meta_data($bytes)['seekable']||($stat['mode']&0170000)!==0100000||$stat['size']<$offset)throw new RuntimeException('Quota requires a sized regular-file stream.');
    $size=$stat['size']-$offset;
   }else throw new RuntimeException('Quota requires sized media data.');
   // Strict full inventory is the default. Optional local-only ledger requires exclusive
   // managed writers and an operator-attested no-out-of-band-write deployment.
   $ledger=(bool)($site->publisher_profile['storage_managed_ledger']??false)&&config('filesystems.news_media')==='local'&&!config('filesystems.disks.news_objects.bucket')&&!\App\Models\PublisherStorageProfile::where('website_id',$siteId)->where('purpose','media')->exists();
   $ledgerPath='quota-locks/'.$siteId.'.json';$baseline=null;
   if(!$ledger&&$disk->exists($ledgerPath))$disk->delete($ledgerPath);
   if($ledger&&$disk->exists($ledgerPath)){
    $row=json_decode($disk->get($ledgerPath),true);
    if(is_array($row)&&is_int($row['used']??null)&&$row['used']>=0&&is_int($row['measured']??null)&&$row['measured']>=time()-300&&$row['measured']<=time())$baseline=$row;
   }
   if($baseline===null){
    $snapshot=app(StorageInventory::class)->scan($site);
    if(!$snapshot['local']['complete']||!in_array($snapshot['remote']['status'],['complete','not_configured'],true))throw new RuntimeException('Storage inventory incomplete; media write blocked until it can be measured.');
    $local=$snapshot['local']['bytes']-($snapshot['local']['groups']['watermarked']['bytes']??0)-($snapshot['local']['groups']['imports']['bytes']??0);
    $baseline=['used'=>$local+$snapshot['remote']['bytes'],'measured'=>time()];
   }
   $used=$baseline['used'];
   if($used+$size>$limit*1073741824)throw new RuntimeException('Publisher original media storage quota exceeded.');
   if($ledger){
    // Reserve before writing. Failed/deleted/overwritten files over-count until rescan;
    // a crash must never refund possibly written bytes.
    $tmp=$ledgerPath.'.'.bin2hex(random_bytes(8)).'.tmp';$baseline['used']=$used+$size;
    if(!$disk->put($tmp,json_encode($baseline,JSON_THROW_ON_ERROR))||!rename($disk->path($tmp),$disk->path($ledgerPath)))throw new RuntimeException('Cannot persist quota reservation.');
   }
   $writer();
   // Inventory before the write is now stale; refresh via the normal scheduler.
   app(StorageInventory::class)->request($siteId);
  }finally{flock($fp,LOCK_UN);fclose($fp);}
 }
}
