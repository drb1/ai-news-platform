<?php
namespace Tests\Feature;
use App\Models\{Website,Article};
use App\Editorial\PublicFeed;
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
final class PublicFeedTest extends TestCase{
 use RefreshDatabase;
 public function test_cached_candidates_never_bypass_tenant_visibility():void{
  $this->seed();config(['lnn.public_feed_ttl'=>60,'lnn.deployment_role'=>'production']);
  $a=Website::firstOrFail();$b=Website::create(['organisation_id'=>$a->organisation_id,'name'=>'Other','domain'=>'other-feed.test','active'=>true]);
  $ctx=app(CurrentSite::class);$ctx->run($a,function()use($ctx,$b){
   $article=Article::visible()->first();if(!$article){$category=\App\Models\Category::firstOrFail();$user=\App\Models\User::create(['name'=>'Cache author','email'=>'cache-author@example.test','password'=>'test-password-123']);$article=Article::create(['category_id'=>$category->id,'user_id'=>$user->id,'slug'=>'cache-test','title'=>'Cache test','body'=>'Story','status'=>'published','published_at'=>now()->subMinute()]);}
   $query=fn()=>Article::visible()->latest('published_at')->orderByDesc('id');
   $feed=app(PublicFeed::class);$rows=$feed->rows($query(),'latest',60,false);
   $this->assertContains($article->id,$rows->pluck('id')->all());
   $ctx->run($b,function()use($feed,$query){$this->assertCount(0,$feed->rows($query(),'latest',60,false));});
   Article::whereKey($article->id)->toBase()->update(['status'=>'draft']);
   $this->assertNotContains($article->id,$feed->rows($query(),'latest',60,false)->pluck('id')->all());
  });
 }
 public function test_stale_candidates_are_revalidated_against_live_visibility():void{
  $this->seed();
  config(['cache.default'=>'array','lnn.public_feed_ttl'=>20,'lnn.public_feed_stale_seconds'=>10,'lnn.public_feed_single_flight'=>true]);
  $site=Website::firstOrFail();
  app(CurrentSite::class)->run($site,function()use($site){
   $category=\App\Models\Category::firstOrFail();
   $user=\App\Models\User::create(['name'=>'Stale author','email'=>'stale-feed@example.test','password'=>'test-password-123']);
   $a=Article::create(['category_id'=>$category->id,'user_id'=>$user->id,'slug'=>'stale-test','title'=>'Stale test','body'=>'Story','status'=>'published','published_at'=>now()->subMinute()]);
   $query=fn()=>Article::visible()->latest('published_at')->orderByDesc('id');
   $feed=app(PublicFeed::class);
   $this->assertContains($a->id,$feed->rows($query(),'stale-test',4,false)->pluck('id')->all());
   $revision=\Illuminate\Support\Facades\Cache::get(PublicFeed::key($site->id),'initial');
   $key='public-feed:v1:'.$site->id.':ne:'.$revision.':'.hash('sha256','stale-test:4').':single-flight-v1:refresh';
   $this->travel(20)->seconds();
   $lock=\Illuminate\Support\Facades\Cache::lock($key,10);
   $this->assertTrue($lock->get());
   try{
    Article::whereKey($a->id)->toBase()->update(['status'=>'draft']);
    $this->assertNotContains($a->id,$feed->rows($query(),'stale-test',4,false)->pluck('id')->all());
   }finally{$lock->release();$this->travelBack();}
  });
 }
 public function test_homepage_uses_bounded_feed_without_archive_count_and_keeps_later_pages():void{
  $this->seed();
  config(['lnn.public_feed_ttl'=>60]);
  $site=Website::firstOrFail();
  app(CurrentSite::class)->run($site,function(){
   $category=\App\Models\Category::firstOrFail();
   $user=\App\Models\User::create(['name'=>'Home author','email'=>'home-feed-author@example.test','password'=>'test-password-123']);
   for($i=1;$i<=15;$i++)Article::create(['category_id'=>$category->id,'user_id'=>$user->id,'slug'=>'home-perf-'.$i,'title'=>'Performance story '.$i,'body'=>'Story','status'=>'published','published_at'=>now()->subMinutes($i),'featured'=>true]);
  });
  $db=\Illuminate\Support\Facades\DB::connection();
  $db->flushQueryLog();$db->enableQueryLog();
  try{
   $this->get('http://'.$site->domain.'/')->assertOk()->assertViewHas('articles',fn($rows)=>$rows instanceof \Illuminate\Pagination\Paginator&&$rows->count()===12&&$rows->hasMorePages());
   $queries=$db->getQueryLog();
  }finally{$db->disableQueryLog();$db->flushQueryLog();}
  foreach($queries as $query){
   $sql=strtolower($query['query']);
   $this->assertFalse(str_contains($sql,'count(*) as aggregate')&&str_contains($sql,'articles'),'Homepage must not count the archive: '.$sql);
  }
  $this->get('http://'.$site->domain.'/?page=2')->assertOk()->assertViewHas('articles',fn($rows)=>$rows instanceof \Illuminate\Pagination\LengthAwarePaginator&&$rows->currentPage()===2);
 }


 public function test_unavailable_feed_store_uses_ranked_live_candidates():void{
  $this->seed();
  config(['lnn.public_feed_cache_store'=>'missing_feed_store','lnn.public_feed_ttl'=>20,'lnn.deployment_role'=>'production']);
  $site=Website::firstOrFail();
  app(CurrentSite::class)->run($site,function(){
   $category=\App\Models\Category::firstOrFail();
   $user=\App\Models\User::create(['name'=>'Fallback author','email'=>'fallback-feed-author@example.test','password'=>'test-password-123']);
   $ids=[];
   for($i=1;$i<=2;$i++)$ids[]=Article::create(['category_id'=>$category->id,'user_id'=>$user->id,'slug'=>'fallback-feed-'.$i,'title'=>'Fallback story '.$i,'body'=>'Story','status'=>'published','published_at'=>now()->subMinutes($i)])->id;
   $ranked=array_reverse($ids);
   $feed=app(PublicFeed::class);
   $query=Article::visible()->whereIn('articles.id',$ids)->latest('published_at');
   $this->assertSame($ranked,$feed->rows($query,'fallback-test',2,false,fn()=>$ranked)->pluck('id')->all());
   Article::whereKey($ranked[0])->toBase()->update(['status'=>'draft']);
   $this->assertSame([$ranked[1]],$feed->rows($query,'fallback-test',2,false,fn()=>$ranked)->pluck('id')->all());
  });
 }
}
