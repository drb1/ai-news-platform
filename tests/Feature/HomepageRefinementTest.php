<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Website,User,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class HomepageRefinementTest extends TestCase {
 use RefreshDatabase;
 public function test_homepage_video_shorts_ticker_and_pagination():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Editor','email'=>'homepage-editor@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  app(CurrentSite::class)->run($site,function()use($owner){
   $cat=Category::firstOrFail();
   for($i=1;$i<=15;$i++)Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'fixture-'.$i,'title'=>'Story '.$i,'body'=>'Fixture','status'=>'published','published_at'=>now()->subMinutes($i),'youtube_id'=>$i<=6?'abcdefghijk':null,'is_short'=>$i<=4]);
   $d=array_replace(app(Design::class)->defaults(),['hero_youtube_id'=>'abcdefghijk','sections'=>[['category_id'=>$cat->id,'layout'=>'grid','title'=>'Other section'],['category_id'=>$cat->id,'layout'=>'shorts','title'=>'Short videos']]]);
   WebsiteDesign::create(['draft'=>$d,'published'=>$d,'revision'=>1]);
  });
  $response=$this->get('http://'.$site->domain.'/');
  $response->assertOk()->assertDontSee('images/lnn-round-logo.webp')->assertSee('controls=0',false)->assertSee('class="hero-sound"',false)->assertDontSee('class="hero-video-toolbar"',false)->assertSee('clipboard-write',false)->assertSee('class="hero-youtube-link" href="https://www.youtube.com/watch?v=abcdefghijk" target="_blank" rel="noopener noreferrer"',false)->assertSee('class="page-scroll-progress"',false)->assertDontSee('class="hero-video-actions"',false)->assertSeeInOrder(['class="hero-video-frame"','class="hero-shorts"','Short videos','id="latest-news"','Other section'],false)->assertDontSee('class="pagination"',false);
  $this->assertSame(4,substr_count($response->getContent(),'data-short-media'));
  $response->assertSee('data-short-id="abcdefghijk"',false)->assertSee('id="lead-drawer"',false)->assertDontSee('rel="icon"',false);
  $this->assertSame(5,substr_count($response->getContent(),'class="ticker-story"'));
  $this->get('http://'.$site->domain.'/search?q=Story')->assertOk()->assertSee('class="category-card-grid"',false);
 }
}
