<?php
namespace Tests\Feature;

use App\Editorial\FeedCandidateCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class FeedCandidateCacheTest extends TestCase{
 private function cache():FeedCandidateCache{
  config(['cache.default'=>'array','lnn.public_feed_single_flight'=>true,'lnn.public_feed_stale_seconds'=>10]);
  Cache::flush();
  return app(FeedCandidateCache::class);
 }
 public function test_fresh_and_stale_readers_do_not_duplicate_an_active_refresh():void{
  $cache=$this->cache();
  $calls=0;$select=function()use(&$calls){$calls++;return [$calls];};
  $key='public-feed:test:revision-a:ne';
  $this->assertSame([1],$cache->remember($key,20,$select));
  $this->assertSame([1],$cache->remember($key,20,$select));
  $this->assertSame(1,$calls);
  // Fresh TTL is 16–20 seconds. At second 20 the hard TTL is not reached.
  $this->travel(20)->seconds();
  $lock=Cache::lock($key.':single-flight-v1:refresh',10);
  $this->assertTrue($lock->get());
  try{
   $this->assertSame([1],$cache->remember($key,20,$select));
   $this->assertSame(1,$calls);
   $this->assertSame([2],$cache->remember('public-feed:test:revision-b:ne',20,$select));
  }finally{$lock->release();}
  $this->assertSame([3],$cache->remember($key,20,$select));
  $this->travelBack();
 }
 public function test_hard_expiration_and_cold_contention_fall_back_to_live_selection():void{
  $cache=$this->cache();$key='public-feed:test:expired';
  $this->assertSame([1],$cache->remember($key,20,fn()=>[1]));
  $this->travel(31)->seconds();
  $lock=Cache::lock($key.':single-flight-v1:refresh',10);
  $this->assertTrue($lock->get());
  try{
   $this->assertSame([2],$cache->remember($key,20,fn()=>[2]));
   $this->assertNull(Cache::get($key.':single-flight-v1'));
  }finally{$lock->release();}
  $this->assertSame([3],$cache->remember($key,20,fn()=>[3]));
  $this->travelBack();
 }
 public function test_empty_candidate_result_is_cached_and_locks_release_on_error():void{
  $cache=$this->cache();$key='public-feed:test:empty';
  $this->assertSame([],$cache->remember($key,20,fn()=>[]));
  $this->assertSame([],$cache->remember($key,20,fn()=>throw new \RuntimeException('Should not regenerate')));
  $failure='public-feed:test:failure';
  try{$cache->remember($failure,20,fn()=>throw new \RuntimeException('Expected failure'));$this->fail('Expected exception');}
  catch(\RuntimeException $e){$this->assertSame('Expected failure',$e->getMessage());}
  $this->assertSame([7],$cache->remember($failure,20,fn()=>[7]));
 }

 public function test_dedicated_store_isolated_from_default_cache_and_revision():void{
  $cache=$this->cache();
  config(['cache.stores.feed_trial'=>['driver'=>'array','serialize'=>false],'lnn.public_feed_cache_store'=>'feed_trial']);
  $key='public-feed:trial:'.bin2hex(random_bytes(6));
  $this->assertSame([17],$cache->remember($key,20,fn()=>[17]));
  $this->assertNull(Cache::get($key.':single-flight-v1'));
  $this->assertSame([17],Cache::store('feed_trial')->get($key.':single-flight-v1')['ids']);
  $revision=\App\Editorial\PublicFeed::key(999999);
  Cache::put($revision,'default-revision',60);
  \App\Editorial\PublicFeed::invalidate(999999);
  $this->assertSame('default-revision',Cache::get($revision));
  $this->assertIsString(Cache::store('feed_trial')->get($revision));
  $this->artisan('news:feed-cache-check',['--store'=>'feed_trial'])->assertExitCode(0);
  $this->artisan('news:feed-cache-check',['--store'=>'missing_feed_store'])->assertExitCode(1);
 }
}
