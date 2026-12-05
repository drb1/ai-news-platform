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
}
