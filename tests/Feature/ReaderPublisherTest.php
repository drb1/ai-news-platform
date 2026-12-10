<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Website,User,Advertisement,MediaAsset};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class ReaderPublisherTest extends TestCase{
 use RefreshDatabase;
 public function test_article_renders_and_shares_with_related_news_and_sitemap():void{
  $this->seed();$site=Website::firstOrFail();$user=User::create(['name'=>'Reporter','email'=>'reader-test@example.test','password'=>'password-123456']);
  [$a,$ad]=app(CurrentSite::class)->run($site,function()use($user){
   $cat=Category::firstOrFail();
   $data=['category_id'=>$cat->id,'user_id'=>$user->id,'body'=>'Example article body','status'=>'published','published_at'=>now()->subMinute()];
   $a=Article::create($data+['slug'=>'reader-test','title'=>'Reader headline','image_path'=>'example.jpg']);
   Article::create($data+['slug'=>'related-test','title'=>'Related headline']);
   $media=MediaAsset::create(['user_id'=>$user->id,'name'=>'Banner','path'=>'sample.jpg']);
   $ad=Advertisement::create(['media_asset_id'=>$media->id,'name'=>'Banner','placement'=>'spotlight_left','destination'=>'https://example.com','starts_at'=>now()->subMinute(),'active'=>true]);
   return [$a,$ad];
  });
  $root='http://'.$site->domain;
  $this->get($root.'/news/reader-test')->assertOk()->assertSee('Reader headline')->assertSee('Related headline')->assertSee('NewsArticle')->assertSee('property="og:image"',false);
  $this->assertDatabaseHas('articles',['id'=>$a->id,'views'=>1]);
  $this->get($root.'/sitemap.xml')->assertOk()->assertSee('sitemap-1.xml');
  $this->get($root.'/news-sitemap.xml')->assertOk()->assertSee('Reader headline');
  $this->post($root.'/metrics/ad/'.$ad->id.'/impression')->assertNoContent();
  $this->get($root.'/metrics/ad/'.$ad->id.'/click')->assertRedirect('https://example.com');
  $this->assertDatabaseHas('advertisements',['id'=>$ad->id,'impressions'=>1,'clicks'=>1]);
  $this->post($root.'/metrics/ad/'.$ad->id.'/click')->assertNoContent();
  $this->post($root.'/metrics/ad/'.$ad->id.'/impression',[],['Sec-GPC'=>'1'])->assertNoContent();
  $this->post($root.'/metrics/ad/'.$ad->id.'/click',[],['DNT'=>'1'])->assertNoContent();
  $this->get($root.'/metrics/ad/'.$ad->id.'/click',['Sec-GPC'=>'1'])->assertRedirect('https://example.com');
  $this->assertDatabaseHas('advertisements',['id'=>$ad->id,'impressions'=>1,'clicks'=>2]);
  app(CurrentSite::class)->run($site,fn()=>$ad->update(['active'=>false]));
  $this->post($root.'/metrics/ad/'.$ad->id.'/click')->assertNoContent();
  $this->assertDatabaseHas('advertisements',['id'=>$ad->id,'clicks'=>2]);
  $this->get($root.'/en/about')->assertOk()->assertSee('About us');
  $this->get($root.'/newsroom/publisher-profile')->assertRedirect();
 }
 public function test_ad_sizes():void{
  $this->assertSame('300 × 300 px',Design::adSize('spotlight_left'));
  $this->assertSame('1200 × 120 px',Design::adSize('category_top'));
 }
}