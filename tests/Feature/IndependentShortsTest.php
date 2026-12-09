<?php
namespace Tests\Feature;
use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class IndependentShortsTest extends TestCase{
 use RefreshDatabase;
 public function test_published_short_appears_without_news_design_section_or_translation():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Publisher','email'=>'shorts-test@example.test','password'=>'testing-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $category=app(CurrentSite::class)->run($site,fn()=>Category::firstOrFail());
  $base='http://'.$site->domain;
  $data=['source_language'=>'en','title'=>'Independent vertical clip','body'=>'Video caption','youtube_id'=>'abcdefghijk','category_id'=>$category->id,'status'=>'published'];
  $this->actingAs($owner)->post($base.'/newsroom/shorts',$data)->assertRedirect();
  $short=app(CurrentSite::class)->run($site,fn()=>Article::shorts()->firstOrFail());
  $this->assertTrue($short->is_short);
  $this->get($base.'/newsroom/shorts')->assertOk()->assertSee($short->title);
  $this->get($base.'/newsroom')->assertOk()->assertDontSee($short->title);
  $this->get($base.'/newsroom/shorts/'.$short->id.'/edit')->assertOk()->assertSee('Edit short');
  foreach(['/','/en','/shorts','/en/shorts'] as $path)$this->get($base.$path)->assertOk()->assertSee($short->title)->assertSee('data-short-id="abcdefghijk"',false)->assertSee('https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg',false);
  $this->get($base.'/')->assertSee('class="hero-video-frame"',false)->assertSee('/embed/abcdefghijk',false);
  $this->get($base.'/en/search?q=Independent')->assertOk()->assertDontSee($short->title);
  $this->get($base.'/en/category/'.$category->slug)->assertOk()->assertDontSee($short->title);
  $this->get($base.'/en/news/'.$short->slug)->assertRedirect($base.'/en/shorts?page=1#short-'.$short->id);
  app(CurrentSite::class)->run($site,fn()=>$short->update(['status'=>'draft']));
  $this->get($base.'/shorts')->assertOk()->assertDontSee($short->title);
  $this->get($base.'/en/news/'.$short->slug)->assertNotFound();
 }
}
