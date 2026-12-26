<?php
namespace Tests\Feature;

use App\Editorial\AdOptimisation;
use App\Models\{Advertisement,Article,Category,MediaAsset,User,Website};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class VideoAdvertisementTest extends TestCase
{
    use RefreshDatabase;

    private function publisher(): array
    {
        $this->seed();
        Storage::fake('local');
        $site=Website::firstOrFail();
        $owner=User::create(['name'=>'Video advertiser','email'=>'video-ads@example.test','password'=>'testing-password-123']);
        $site->members()->attach($owner->id,['role'=>'owner']);
        return [$site,$owner,'http://'.$site->domain];
    }

    public function test_video_campaign_upload_picker_delivery_and_validation(): void
    {
        [$site,$owner,$url]=$this->publisher();
        $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other publisher','domain'=>'other-video-ads.example.test','active'=>true]);
        $data=['name'=>'Portrait video creative','placements'=>['home_vertical','article_vertical','article_vertical_left'],'destination'=>'https://example.test','starts_at'=>now()->subMinute()->toDateTimeString(),'active'=>1];
        $endpoint=$url.'/newsroom/advertisements';
        $this->actingAs($owner)->post($endpoint,$data+['creative_upload'=>UploadedFile::fake()->create('ad.mp4',20500,'video/mp4')])->assertSessionHasErrors('creative_upload');
        $this->post($endpoint,$data+['creative_upload'=>UploadedFile::fake()->create('ad.pdf',10,'application/pdf')])->assertSessionHasErrors('creative_upload');
        $bytes=hex2bin('00000018667479706d703432000000006d70343269736f6d').str_repeat('x',128);
        $upload=UploadedFile::fake()->createWithContent('ad.mp4',$bytes)->mimeType('video/mp4');
        $this->post($endpoint,$data+['creative_upload'=>$upload])->assertRedirect()->assertSessionHasNoErrors();
        $ad=app(CurrentSite::class)->run($site,function()use($data,$bytes){
            $ad=Advertisement::where('name',$data['name'])->with('media')->sole();
            $this->assertSame($data['placements'],$ad->placementKeys());
            $this->assertSame('video/mp4',$ad->media->videoMime());
            $this->assertSame($bytes,Storage::disk('local')->get($ad->media->path));
            $this->assertSame('Video original',AdOptimisation::status($ad->media)['status']);
            $this->assertSame('skipped',AdOptimisation::process($ad->media));
            $this->assertFalse(AdOptimisation::status($ad->media)['retry']);
            return $ad;
        });
        $this->getJson($endpoint.'/media?q=Portrait')->assertOk()->assertJsonPath('items.0.type','video')->assertJsonPath('items.0.id',$ad->media_asset_id);
        $this->getJson($url.'/newsroom/media/editor-picker?q=Portrait')->assertOk()->assertJsonCount(0,'items');
        $this->get($endpoint.'/'.$ad->id.'/edit')->assertOk()->assertSee('Video original')->assertSee('Article vertical left')->assertSee('Article vertical right')->assertSee('data-current-preview',false);
        $this->get($endpoint.'/creative/'.$ad->media_asset_id)->assertOk()->assertHeader('Content-Type','video/mp4');
        $public=$url.'/advertisements/'.$ad->id.'/image';
        $this->get($public)->assertOk()->assertHeader('Content-Type','video/mp4');
        $this->get($public.'?w=360')->assertNotFound();
        $this->withHeader('Range','bytes=0-15')->get($public)->assertStatus(206)->assertHeader('Content-Range','bytes 0-15/'.strlen($bytes));
        $this->flushHeaders();
        $this->get('http://'.$other->domain.'/advertisements/'.$ad->id.'/image')->assertNotFound();
        app(CurrentSite::class)->run($site,fn()=>$ad->update(['active'=>false]));
        $this->get($public)->assertNotFound();
        $this->get($endpoint.'/creative/'.$ad->media_asset_id)->assertOk();
    }

    public function test_private_remote_video_supports_ranges_and_live_visibility(): void
    {
        [$site,$owner,$url]=$this->publisher();
        Storage::fake('news_objects');
        $bytes='0123456789abcdef';
        $ad=app(CurrentSite::class)->run($site,function()use($site,$owner,$bytes){
            $path='sites/'.$site->id.'/objects/library/video.webm';
            Storage::disk('news_objects')->put($path,$bytes);
            $asset=MediaAsset::create(['user_id'=>$owner->id,'path'=>$path,'name'=>'WebM creative']);
            return Advertisement::create(['media_asset_id'=>$asset->id,'name'=>'Remote video','placement'=>'home_top','destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subMinute()]);
        });
        $public=$url.'/advertisements/'.$ad->id.'/image';
        $response=$this->withHeader('Range','bytes=3-7')->get($public)->assertStatus(206)->assertHeader('Content-Type','video/webm')->assertHeader('Content-Range','bytes 3-7/16')->assertHeader('Content-Length','5');
        $this->assertSame('34567',$response->streamedContent());
        $response=$this->withHeader('Range','bytes=-3')->get($public)->assertStatus(206)->assertHeader('Content-Range','bytes 13-15/16');
        $this->assertSame('def',$response->streamedContent());
        $this->withHeader('Range','bytes=100-')->get($public)->assertStatus(416)->assertHeader('Content-Range','bytes */16');
        $this->flushHeaders();
        $this->call('HEAD',$public)->assertOk()->assertHeader('Content-Length','16');
        app(CurrentSite::class)->run($site,fn()=>$ad->update(['ends_at'=>now()->subSecond()]));
        $this->get($public)->assertNotFound();
    }

    public function test_portrait_placements_are_opt_in_and_publish_across_themes_and_builder(): void
    {
        [$site,$owner,$url]=$this->publisher();
        $category=app(CurrentSite::class)->run($site,function()use($site,$owner){
            $cat=Category::firstOrFail();
            Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'title'=>'Portrait ad story','slug'=>'portrait-ad-story','body'=>'Public news','status'=>'published','published_at'=>now()->subMinute()]);
            $media=MediaAsset::create(['user_id'=>$owner->id,'name'=>'Portrait sponsor','path'=>'sites/'.$site->id.'/library/portrait.mp4']);
            Advertisement::create(['name'=>'Portrait campaign','media_asset_id'=>$media->id,'placement'=>'home_vertical','additional_placements'=>['category_vertical','article_vertical','article_vertical_left','article_top'],'destination'=>'https://example.test','active'=>true,'starts_at'=>now()->subMinute()]);
            return $cat;
        });
        $this->get($url.'/')->assertOk()->assertDontSee('data-ad-slot="home_vertical"',false);
        $articleUrl=$url.'/news/portrait-ad-story';
        $this->get($articleUrl)->assertOk()->assertDontSee('data-ad-slot="article_vertical"',false)->assertDontSee('data-ad-slot="article_vertical_left"',false)->assertDontSee('article-sidebar-layout',false);
        $designUrl=$url.'/newsroom/design';
        $data=['revision'=>0,'template'=>'lead','name'=>'Portrait news','accent'=>'#b4232b','header'=>'#142539','menu_mode'=>'all','slots'=>['home_top','article_top','article_bottom'],'vertical_slots'=>Design::VERTICAL_SLOTS];
        $this->actingAs($owner)->post($designUrl.'/draft',$data)->assertRedirect()->assertSessionHasNoErrors();
        $preview=$this->get($designUrl.'/preview')->assertOk()->assertSee('data-ad-slot="home_vertical"',false)->assertSee('data-ad-video',false);
        $dom=new \DOMDocument();
        @$dom->loadHTML($preview->getContent());
        $xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//aside[@data-ad-slot="home_vertical"]/a[@href="https://example.test"]/video[@data-ad-video and not(@controls)]')->length);
        $this->assertSame(1,$xpath->query('//aside[@data-ad-slot="home_vertical"]/button[@data-ad-video-play and @hidden]')->length);
        $this->assertSame(1,$xpath->query('//aside[@data-ad-slot="home_vertical"]/a/span[@data-ad-video-fallback and @hidden]')->length);
        $this->assertSame(1,$xpath->query('//aside[@data-ad-slot="home_vertical"]/a/video[@autoplay and @muted and @playsinline and @data-ad-src and not(@src)]')->length);
        $this->assertSame(1,$xpath->query('//aside[@data-ad-slot="home_vertical"]/a')->length);
        $this->get($url.'/')->assertOk()->assertDontSee('data-ad-slot="home_vertical"',false);
        $this->post($designUrl.'/publish',['revision'=>1])->assertRedirect();
        $revision=2;
        foreach(array_keys(Design::TEMPLATES) as $template){
            $this->post($designUrl.'/draft',array_replace($data,['revision'=>$revision,'template'=>$template]))->assertRedirect()->assertSessionHasNoErrors();
            $this->post($designUrl.'/publish',['revision'=>++$revision])->assertRedirect();$revision++;
            $this->get($url.'/')->assertOk()->assertSee('vertical-ad video-ad',false)->assertSee('data-ad-slot="home_vertical"',false);
            $articleResponse=$this->get($articleUrl)->assertOk()->assertSee('data-ad-slot="article_vertical"',false)->assertSee('data-ad-slot="article_vertical_left"',false);
            $articleDom=new \DOMDocument();
            @$articleDom->loadHTML($articleResponse->getContent());
            $articleXpath=new \DOMXPath($articleDom);
            $layout='//div[contains(concat(" ",normalize-space(@class)," ")," article-sidebar-layout ") and contains(concat(" ",normalize-space(@class)," ")," has-vertical-ad ")]';
            $this->assertSame(1,$articleXpath->query($layout.'/div[contains(@class,"article-sidebar-main")]/article')->length,$template);
            $this->assertSame(1,$articleXpath->query($layout.'/aside[@data-article-ad-side="right"]/div[contains(@class,"article-vertical-track")]/div[@data-article-vertical-ads]/aside[@data-ad-slot="article_vertical"]/a/video')->length,$template);
            $this->assertSame(1,$articleXpath->query($layout.'/aside[@data-article-ad-side="left"]/div[contains(@class,"article-vertical-track")]/div[@data-article-vertical-ads]/aside[@data-ad-slot="article_vertical_left"]/a/video')->length,$template);
            $this->assertSame(1,$articleXpath->query('//aside[@data-ad-slot="article_vertical_left"]')->length,$template);
            $this->assertSame(0,$articleXpath->query('//article//aside[@data-ad-slot="article_vertical_left"]')->length,$template);
            $this->assertSame(1,$articleXpath->query('//aside[@data-ad-slot="article_vertical"]')->length,$template);
            $this->assertSame(0,$articleXpath->query('//article//aside[@data-ad-slot="article_vertical"]')->length,$template);
            $this->assertSame(1,$articleXpath->query('//article/aside[@data-ad-slot="article_top"]/a/video')->length,$template);
            $this->assertSame(1,$articleXpath->query('//aside[@data-ad-slot="article_top"]')->length,$template);
        }
        $this->get($url.'/category/'.$category->slug)->assertOk()->assertSee('data-ad-slot="category_vertical"',false);
        $this->get($url.'/news/portrait-ad-story')->assertOk()->assertSee('data-ad-slot="article_vertical"',false);
        $data=array_replace($data,['revision'=>$revision,'homepage_mode'=>'blocks','homepage_blocks'=>[['id'=>str_repeat('a',24),'type'=>'ad','placement'=>'home_vertical']]]);
        $this->post($designUrl.'/draft',$data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($designUrl.'/publish',['revision'=>++$revision])->assertRedirect();$revision++;
        $this->get($url.'/')->assertOk()->assertSee('data-homepage-layout="blocks"',false)->assertSee('data-ad-slot="home_vertical"',false);
        $this->post($designUrl.'/draft',array_replace($data,['revision'=>$revision,'homepage_blocks'=>[['id'=>str_repeat('b',24),'type'=>'headlines']]]))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($designUrl.'/publish',['revision'=>++$revision])->assertRedirect();
        $this->get($url.'/')->assertOk()->assertDontSee('data-ad-slot="home_vertical"',false);
        // Keep the slot published but pause the only campaign: no ad-only rail.
        $this->post($designUrl.'/draft',array_replace($data,['revision'=>$revision+1,'template'=>'lead']))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($designUrl.'/publish',['revision'=>$revision+2])->assertRedirect();
        app(CurrentSite::class)->run($site,fn()=>Advertisement::where('name','Portrait campaign')->update(['active'=>false]));
        $this->get($articleUrl)->assertOk()->assertDontSee('data-ad-slot="article_vertical"',false)->assertDontSee('data-ad-slot="article_vertical_left"',false)->assertDontSee('article-sidebar-layout',false);
    }
}
