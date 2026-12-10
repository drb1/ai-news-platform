<?php
namespace Tests\Feature;

use App\Editorial\NewsImageIndex;
use App\Models\{Article,Category,Organisation,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CloudNewsImageDeliveryTest extends TestCase{
 use RefreshDatabase;
 public function test_cached_public_image_survives_origin_outage_but_not_unpublishing():void{
  if(!extension_loaded('gd')||!function_exists('imagewebp'))$this->markTestSkipped('GD WebP required.');
  Storage::fake('local');Storage::fake('news_objects');
  config(['lnn.news_image_origin_ttl'=>21600,'lnn.news_image_cdn_ttl'=>0]);
  $org=Organisation::create(['slug'=>'image-delivery','name'=>'Image delivery']);
  $site=Website::create(['organisation_id'=>$org->id,'name'=>'Publisher','domain'=>'image-cache.example.test','active'=>true]);
  $owner=User::create(['name'=>'Editor','email'=>'image-cache@example.test','password'=>'test-password']);
  $source='sites/'.$site->id.'/objects/articles/source.png';
  $im=imagecreatetruecolor(80,60);ob_start();imagepng($im);$bytes=ob_get_clean();
  Storage::disk('news_objects')->put($source,$bytes);
  $article=app(CurrentSite::class)->run($site,function()use($source,$owner){
   $cat=Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']);
   return Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'cloud-cache','title'=>'Cloud cache','body'=>'Published content','status'=>'published','published_at'=>now()->subMinute(),'image_path'=>$source]);
  });
  $url='http://'.$site->domain.'/news/cloud-cache/image';
  $this->get($url)->assertOk()->assertHeader('X-News-Image-Cache','MISS');
  // Simulate inaccessible origin without a managed mutation. A warm cache hit
  // must still serve the existing branded derivative without contacting it.
  Storage::disk('news_objects')->delete($source);
  $this->get($url)->assertOk()->assertHeader('X-News-Image-Cache','HIT');
  app(CurrentSite::class)->run($site,fn()=>$article->update(['status'=>'draft']));
  $this->get($url)->assertNotFound();
  app(CurrentSite::class)->run($site,function()use($article,$source){
   $article->update(['status'=>'published','published_at'=>now()->subMinute()]);
   NewsImageIndex::mutate($source,fn()=>null);
  });
  $this->get($url)->assertNotFound();
 }
}
