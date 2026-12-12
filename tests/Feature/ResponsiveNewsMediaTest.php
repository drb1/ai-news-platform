<?php
namespace Tests\Feature;

use App\Editorial\NewsImage;
use App\Models\{Article,Category,Organisation,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class ResponsiveNewsMediaTest extends TestCase{
 use RefreshDatabase;

 public function test_renderer_preserves_aspect_ratio_branding_and_full_size():void{
  $source=UploadedFile::fake()->image('source.jpg',1600,800);
  $logo=UploadedFile::fake()->image('logo.png',100,50);
  $full=NewsImage::render($source->getPathname(),$logo->getPathname());
  $this->assertSame([1600,800],array_slice(getimagesizefromstring($full),0,2));
  foreach(NewsImage::WIDTHS as $width){
   $bytes=NewsImage::render($source->getPathname(),$logo->getPathname(),$width);
   $this->assertSame([$width,intdiv($width,2),IMAGETYPE_WEBP],array_slice(getimagesizefromstring($bytes),0,3));
  }
  $small=UploadedFile::fake()->image('small.jpg',160,80);
  $this->assertSame([160,80],array_slice(getimagesizefromstring(NewsImage::render($small->getPathname(),$logo->getPathname(),640)),0,2));
  $this->expectException(\InvalidArgumentException::class);
  NewsImage::render($source->getPathname(),$logo->getPathname(),99999);
 }

 public function test_public_variants_are_bounded_revalidated_and_tenant_scoped():void{
  $this->seed();Storage::fake('local');
  config(['lnn.responsive_news_images'=>true]);
  $site=Website::firstOrFail();
  $user=User::create(['name'=>'Image editor','email'=>'responsive-media@example.test','password'=>'test-password-123456']);
  $path='sites/'.$site->id.'/images/responsive-test.jpg';
  $upload=UploadedFile::fake()->image('source.jpg',1600,800);
  Storage::disk('local')->put($path,file_get_contents($upload->getPathname()));
  $article=app(CurrentSite::class)->run($site,fn()=>Article::create([
   'user_id'=>$user->id,'category_id'=>Category::firstOrFail()->id,'slug'=>'responsive-media-test','title'=>'Responsive media','body'=>'Image test article','source_language'=>'ne','image_path'=>$path,'status'=>'published','published_at'=>now()->subMinute(),
  ]));
  $url='http://'.$site->domain.'/news/'.$article->slug.'/image';
  $full=$this->get($url)->assertOk()->assertHeader('Content-Type','image/webp');
  $this->assertSame([1600,800],array_slice(getimagesize($full->baseResponse->getFile()->getPathname()),0,2));
  $small=$this->get($url.'?edition=ne&w=320')->assertOk()->assertHeader('Content-Type','image/webp');
  $this->assertSame([320,160],array_slice(getimagesize($small->baseResponse->getFile()->getPathname()),0,2));
  $etag=$small->baseResponse->getEtag();
  $this->assertNotEmpty($etag);
  $this->assertNotSame($full->baseResponse->getEtag(),$etag);
  $this->get($url.'?edition=ne&w=320',['If-None-Match'=>$etag])->assertStatus(304);
  $this->get($url.'?w=99999')->assertNotFound();
  $this->get($url.'?w[]=320')->assertNotFound();
  $other=Website::create(['organisation_id'=>Organisation::create(['name'=>'Other','slug'=>'responsive-other'])->id,'name'=>'Other','domain'=>'responsive-other.example.test','active'=>true]);
  $this->get('http://'.$other->domain.'/news/'.$article->slug.'/image?w=320')->assertNotFound();
  config(['lnn.responsive_news_images'=>false]);
  $disabled=$this->get($url.'?w=320')->assertOk();
  $this->assertSame([1600,800],array_slice(getimagesize($disabled->baseResponse->getFile()->getPathname()),0,2));
  $this->assertSame('',NewsImage::srcset($url));
  config(['lnn.responsive_news_images'=>true]);
  app(CurrentSite::class)->run($site,fn()=>$article->update(['status'=>'draft']));
  $this->get($url.'?edition=ne&w=320',['If-None-Match'=>$etag])->assertNotFound();
 }

 public function test_srcset_preserves_edition_and_uses_only_allowed_sizes():void{
  config(['lnn.responsive_news_images'=>true]);
  $this->assertSame('/news/example/image?edition=en&w=320 320w, /news/example/image?edition=en&w=640 640w, /news/example/image?edition=en&w=960 960w, /news/example/image?edition=en&w=1280 1280w',NewsImage::srcset('/news/example/image?edition=en'));
 }
}
