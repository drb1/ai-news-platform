<?php
namespace Tests\Feature;

use App\Models\{Article,Category,MediaAsset,User,Website};
use App\Editorial\CentralMedia;
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CentralMediaHostTest extends TestCase{
 use RefreshDatabase;
 public function test_central_host_serves_only_published_tenant_media():void{
  if(!extension_loaded('gd')||!function_exists('imagewebp'))$this->markTestSkipped('GD WebP required.');
  $this->seed();Storage::fake('local');
  config(['lnn.central_media_host'=>'cdn.example.test','lnn.news_image_cdn_ttl'=>60,'lnn.responsive_news_images'=>true,'lnn.deployment_role'=>'production']);
  $site=Website::firstOrFail();$site->update(['publisher_profile'=>['central_media_enabled'=>true],'active'=>true,'search_indexing'=>true]);
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other publisher','domain'=>'other-cdn.example.test','active'=>true,'publisher_profile'=>['central_media_enabled'=>true]]);
  $user=User::create(['name'=>'CDN editor','email'=>'central-media@example.test','password'=>'test-password-123456']);
  $img=imagecreatetruecolor(80,60);ob_start();imagepng($img);$bytes=ob_get_clean();
  [$a,$asset,$unused]=app(CurrentSite::class)->run($site,function()use($site,$user,$bytes){
   $cat=Category::create(['slug'=>'cdn-test','name_ne'=>'समाचार','name_en'=>'CDN']);
   $source='sites/'.$site->id.'/articles/test.png';Storage::disk('local')->put($source,$bytes);
   $asset=MediaAsset::create(['user_id'=>$user->id,'name'=>'inline','path'=>$source]);
   $unusedPath='sites/'.$site->id.'/articles/unused.png';Storage::disk('local')->put($unusedPath,$bytes);
   $unused=MediaAsset::create(['user_id'=>$user->id,'name'=>'unused','path'=>$unusedPath]);
   $a=Article::create(['category_id'=>$cat->id,'user_id'=>$user->id,'slug'=>'central-test','title'=>'Central test','body'=>'Published story','status'=>'published','published_at'=>now()->subMinute(),'image_path'=>$source,'source_language'=>'ne','inline_media'=>[['asset_id'=>$asset->id,'after'=>1]],'revision'=>1]);
   $this->assertSame('https://cdn.example.test/media/'.$site->id.'/'.$a->id.'/ne/featured.webp',CentralMedia::featured($a,false));
   return [$a,$asset,$unused];
  });
  $base='https://cdn.example.test/media/'.$site->id.'/'.$a->id;
  $r=$this->get($base.'/ne/featured.webp?w=320')->assertOk()->assertHeader('Content-Type','image/webp');
  $this->assertStringContainsString('s-maxage=60',$r->baseResponse->headers->get('Cache-Control'));
  $this->assertFalse($r->baseResponse->headers->has('Set-Cookie'));
  foreach(['Authorization'=>'Bearer test-placeholder','Cookie'=>'test_cookie=1'] as $header=>$value){
   $private=$this->get($base.'/ne/featured.webp?w=320',[$header=>$value])->assertOk();
   $this->assertStringContainsString('no-store',$private->baseResponse->headers->get('Cache-Control'));
   $this->assertStringNotContainsString('s-maxage',$private->baseResponse->headers->get('Cache-Control'));
  }
  $this->get($base.'/ne/inline/'.$asset->id.'.webp')->assertOk();
  $site->update(['publisher_profile'=>['central_media_enabled'=>true,'versioned_cdn_urls'=>true]]);
  $url=app(CurrentSite::class)->run($site,fn()=>CentralMedia::featured($a->fresh(),false));
  $this->assertStringContainsString('?v=',$url);
  $this->get($url.'&w=320')->assertOk();
  $this->get($base.'/ne/featured.webp?v='.str_repeat('0',24))->assertNotFound();
  $site->update(['publisher_profile'=>['central_media_enabled'=>true]]);

  foreach([$base.'/en/featured.webp',$base.'/ne/inline/'.$unused->id.'.webp',$base.'/ne/featured.webp?w=999','https://cdn.example.test/media/'.$other->id.'/'.$a->id.'/ne/featured.webp','https://cdn.example.test/newsroom','https://cdn.example.test/platform-admin/login'] as $url){
   $bad=$this->get($url)->assertNotFound();$this->assertStringContainsString('no-store',$bad->baseResponse->headers->get('Cache-Control'));
  }
  $this->get('http://'.$site->domain.'/media/'.$site->id.'/'.$a->id.'/ne/featured.webp')->assertNotFound();
  app(CurrentSite::class)->run($site,fn()=>$a->update(['status'=>'draft']));
  $this->get($base.'/ne/featured.webp')->assertNotFound();
  app(CurrentSite::class)->run($site,fn()=>$a->update(['status'=>'published']));
  $site->update(['publisher_profile'=>['central_media_enabled'=>false]]);
  $this->get($base.'/ne/featured.webp')->assertNotFound();
  app(CurrentSite::class)->run($site,function()use($a){$this->assertStringContainsString('/news/central-test/image',CentralMedia::featured($a,false,false));});
 }
}
