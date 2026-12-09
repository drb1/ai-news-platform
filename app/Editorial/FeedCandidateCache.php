<?php
namespace App\Editorial;

use Illuminate\Support\Facades\Cache;

/** Synchronous single-flight refresh; other readers may use bounded stale IDs. */
final class FeedCandidateCache{
 public static function store():\Illuminate\Cache\Repository{return Cache::store(config('lnn.public_feed_cache_store')?:null);}
 public function remember(string $key,int $ttl,callable $select):array{
  if(!config('lnn.public_feed_single_flight',true))return self::store()->remember($key,$ttl,$select);
  $key.=':single-flight-v1';
  $stale=max(0,min(30,(int)config('lnn.public_feed_stale_seconds',10)));
  // Spread soft expirations of independent feeds without extending the fresh TTL.
  $spread=min(4,intdiv($ttl,5));
  $fresh=$ttl-($spread?hexdec(substr(hash('sha256',$key),0,4))%($spread+1):0);
  $entry=$this->entry($key);
  if($this->fresh($entry))return $entry['ids'];
  $lock=self::store()->lock($key.':refresh',10);
  if($lock->get()){
   try{
    // Another request may have refreshed between the initial read and lock.
    $entry=$this->entry($key);
    if($this->fresh($entry))return $entry['ids'];
    $ids=$select();
    $stamp=now()->timestamp;
    self::store()->put($key,['ids'=>$ids,'fresh_until'=>$stamp+$fresh,'hard_until'=>$stamp+$fresh+$stale],$fresh+$stale);
    return $ids;
   }finally{$lock->release();}
  }
  // A refresh is already in progress. Never serve another revision's IDs.
  if($entry!==null&&now()->timestamp<$entry['hard_until'])return $entry['ids'];
  // Cold/hard-expired cache: allow a short bounded wait, then use a live
  // query without writing a competing cache value. Do not block web workers.
  for($i=0;$i<4;$i++){
   usleep(25000);
   $entry=$this->entry($key);
   if($entry!==null&&now()->timestamp<$entry['hard_until'])return $entry['ids'];
  }
  return $select();
 }
 private function entry(string $key):?array{
  $entry=self::store()->get($key);
  if(!is_array($entry)||!isset($entry['ids'],$entry['fresh_until'],$entry['hard_until'])||!is_array($entry['ids'])||!is_int($entry['fresh_until'])||!is_int($entry['hard_until']))return null;
  return now()->timestamp<$entry['hard_until']?$entry:null;
 }
 private function fresh(?array $entry):bool{return $entry!==null&&now()->timestamp<$entry['fresh_until'];}
}
