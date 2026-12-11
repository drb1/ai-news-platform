<?php
namespace Tests\Feature;
use App\Hosting\{CloudflareCdn,CdnPurgeQueue};
use App\Models\CdnSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
final class CloudflareCdnTest extends TestCase{
 use RefreshDatabase;
 private function setting():CdnSetting{
  config(['lnn.central_media_host'=>'cdn.example.test','lnn.publisher_base_domain'=>'example.test','remote.mode'=>false]);
  $s=new CdnSetting(['zone_id'=>str_repeat('a',32),'zone_name'=>'example.test','token'=>'fake-test-token-never-live','origin_ipv4'=>'1.1.1.1']);$s->id=1;$s->save();return $s;
 }
 public function test_token_is_encrypted_and_purge_is_tenant_scoped():void{
  $s=$this->setting();$this->assertNotSame($s->token,DB::table('cdn_settings')->value('token'));$this->assertSame($s->token,CdnSetting::find(1)->token);$this->assertArrayNotHasKey('token',$s->toArray());
  Http::preventStrayRequests();Http::fake([
   'https://api.cloudflare.com/client/v4/zones/'.str_repeat('a',32)=>Http::response(['success'=>true,'result'=>['name'=>'example.test','status'=>'active']]),
   'https://api.cloudflare.com/client/v4/zones/*/purge_cache'=>Http::response(['success'=>true,'result'=>[]]),
  ]);
  CdnPurgeQueue::enqueue(3,10);CdnPurgeQueue::enqueue(3,10);
  $this->assertSame(1,DB::table('cdn_purges')->count());
  $this->assertSame(1,app(CdnPurgeQueue::class)->process());
  $this->assertSame(0,DB::table('cdn_purges')->count());
  Http::assertSent(fn($r)=>$r->method()==='POST'&&$r['prefixes']===['cdn.example.test/media/3/10/']);
  $this->expectException(\RuntimeException::class);app(CloudflareCdn::class)->purge($s,['example.test/']);
 }
 public function test_failed_purge_is_retained_with_retry():void{
  $this->setting();Http::preventStrayRequests();Http::fake(['https://api.cloudflare.com/*'=>Http::response(['success'=>false],429)]);
  CdnPurgeQueue::enqueue(2);$this->assertSame(0,app(CdnPurgeQueue::class)->process());
  $this->assertDatabaseHas('cdn_purges',['prefix'=>'cdn.example.test/media/2/','attempts'=>1]);
 }

 public function test_purge_batch_collapses_covered_article_prefixes():void{
  $this->setting();Http::preventStrayRequests();Http::fake([
   'https://api.cloudflare.com/client/v4/zones/'.str_repeat('a',32)=>Http::response(['success'=>true,'result'=>['name'=>'example.test','status'=>'active']]),
   'https://api.cloudflare.com/client/v4/zones/*/purge_cache'=>Http::response(['success'=>true,'result'=>[]]),
  ]);
  $this->assertTrue(CdnPurgeQueue::enqueue(3,10));
  $this->assertTrue(CdnPurgeQueue::enqueue(3));
  $this->assertTrue(CdnPurgeQueue::enqueue(4,20));
  $this->assertSame(3,app(CdnPurgeQueue::class)->process());
  $this->assertSame(0,DB::table('cdn_purges')->count());
  Http::assertSent(fn($r)=>$r->method()==='POST'&&count($r['prefixes'])===2&&in_array('cdn.example.test/media/3/',$r['prefixes'],true)&&in_array('cdn.example.test/media/4/20/',$r['prefixes'],true));
 }
 public function test_extended_ttl_falls_back_for_pending_purges_and_unversioned_urls():void{
  $this->setting();config(['lnn.news_image_cdn_ttl'=>60]);
  $site=new \App\Models\Website(['publisher_profile'=>['versioned_cdn_urls'=>true,'news_cdn_ttl'=>300]]);
  $site->id=3;
  $this->assertSame(60,\App\Hosting\CdnCachePolicy::news($site,false));
  $this->assertSame(300,\App\Hosting\CdnCachePolicy::news($site,true));
  CdnPurgeQueue::enqueue(3,10);
  $this->assertSame(60,\App\Hosting\CdnCachePolicy::news($site,true));
  DB::table('cdn_purges')->delete();
  config(['lnn.news_image_cdn_ttl'=>0]);
  $this->assertSame(0,\App\Hosting\CdnCachePolicy::news($site,true));
 }
 public function test_analytics_preserves_cache_status_groups():void{
  $s=$this->setting();Http::preventStrayRequests();Http::fake([
   'https://api.cloudflare.com/client/v4/zones/'.str_repeat('a',32)=>Http::response(['success'=>true,'result'=>['name'=>'example.test','status'=>'active']]),
   'https://api.cloudflare.com/client/v4/graphql'=>Http::response(['data'=>['viewer'=>['zones'=>[['httpRequestsAdaptiveGroups'=>[
    ['count'=>4,'sum'=>['edgeResponseBytes'=>40],'dimensions'=>['cacheStatus'=>'hit']],
    ['count'=>3,'sum'=>['edgeResponseBytes'=>30],'dimensions'=>['cacheStatus'=>'revalidated']],
    ['count'=>3,'sum'=>['edgeResponseBytes'=>60],'dimensions'=>['cacheStatus'=>'miss']],
   ]]]]]]),
  ]);
  $stats=app(CloudflareCdn::class)->analytics($s);
  $this->assertSame(10,$stats['requests']);
  $this->assertEquals(40,$stats['hit_ratio']);
  $this->assertSame(['requests'=>3,'bytes'=>30],$stats['statuses']['revalidated']);
 }
}
