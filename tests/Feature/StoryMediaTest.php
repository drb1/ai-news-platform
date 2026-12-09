<?php
namespace Tests\Feature;
use App\Models\{Article,Category,MediaAsset,User,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\{Design,StoryMedia};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
final class StoryMediaTest extends TestCase{
 use RefreshDatabase;
 public function test_missing_photo_uses_publisher_logo_and_video_has_thumbnail():void{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Publisher','email'=>'story-media@example.test','password'=>'test-password-123456']);
  app(CurrentSite::class)->run($site,function()use($site,$owner){
   $a=Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'title'=>'No photo','slug'=>'no-photo','body'=>'Story','status'=>'published','published_at'=>now()->subMinute()]);
   $this->assertSame('/images/news-placeholder.svg',StoryMedia::thumbnail($a,false,false)['src']);
   $logo=MediaAsset::create(['user_id'=>$owner->id,'name'=>'Logo','path'=>'sites/'.$site->id.'/library/logo.webp']);
   $d=array_replace(app(Design::class)->defaults(),['logo_id'=>$logo->id]);WebsiteDesign::create(['draft'=>$d,'published'=>$d,'revision'=>1]);
   request()->attributes->remove('design.current.'.$site->id);
   $this->assertSame(route('design.logo',[],false),StoryMedia::thumbnail($a,false,false)['src']);
   $a->youtube_id='abcdefghijk';$thumb=StoryMedia::thumbnail($a,true,false);
   $this->assertSame('https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg',$thumb['src']);
   $this->assertContains(route('design.logo',[],false),$thumb['fallbacks']);
   $a->youtube_id='../bad';$this->assertSame(route('design.logo',[],false),StoryMedia::thumbnail($a,true,false)['src']);
  });
 }

 public function test_priority_and_regular_thumbnail_templates_initialize_all_render_variables():void{
  $this->seed();$site=Website::firstOrFail();
  config(['lnn.responsive_news_images'=>true]);
  \Illuminate\Support\Facades\Storage::fake('local');
  app(CurrentSite::class)->run($site,function()use($site){
   $owner=User::create(['name'=>'Thumbnail editor','email'=>'thumbnail-render@example.test','password'=>'test-password-123456']);
   $path='sites/'.$site->id.'/library/photo.png';
   \Illuminate\Support\Facades\Storage::disk('local')->put($path,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l8sAAAAASUVORK5CYII='));
   $a=Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'title'=>'Thumbnail story','slug'=>'thumbnail-render','body'=>'Story','status'=>'published','published_at'=>now()->subMinute(),'image_path'=>$path]);
   $priority=view('themes.story-thumbnail',['item'=>$a,'priorityImage'=>true,'thumbnailEnglish'=>false])->render();
   $this->assertStringContainsString('width="1" height="1"',$priority);
   $this->assertStringContainsString('fetchpriority="high"',$priority);
   $this->assertStringContainsString('srcset=',$priority);
   $regular=view('themes.story-thumbnail',['item'=>$a,'latestImage'=>true,'thumbnailEnglish'=>false])->render();
   $this->assertStringContainsString('sizes="(max-width: 480px) 74vw',$regular);
   $this->assertStringContainsString('loading="lazy"',$regular);
   $this->assertStringNotContainsString('fetchpriority="high"',$regular);
   $a->image_path=null;
   $fallback=view('themes.story-thumbnail',['item'=>$a,'priorityImage'=>true,'thumbnailEnglish'=>false])->render();
   $this->assertStringContainsString('width="3" height="2"',$fallback);
  });
 }
}
