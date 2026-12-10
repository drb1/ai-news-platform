<?php
namespace Tests\Feature;

use App\Editorial\AdminImagePreview;
use App\Models\{Article,Category,MediaAsset,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class AdminImagePreviewTest extends TestCase{
 use RefreshDatabase;
 public function test_private_thumbnails_preserve_originals_and_recheck_permissions_on_conditional_requests():void{
  if(!extension_loaded('gd')||!function_exists('imagewebp'))$this->markTestSkipped('GD WebP required.');
  $this->seed();Storage::fake('local');$disk=Storage::disk('local');
  $site=Website::firstOrFail();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other previews','domain'=>'other-previews.example.test','active'=>true]);
  $owner=User::create(['name'=>'Owner','email'=>'preview-owner@example.test','password'=>'test-password-123456']);
  $writer=User::create(['name'=>'Writer','email'=>'preview-writer@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($writer->id,['role'=>'contributor']);$other->members()->attach($owner->id,['role'=>'owner']);
  $image=imagecreatetruecolor(1200,800);imagefill($image,0,0,imagecolorallocate($image,35,50,65));ob_start();imagepng($image);$original=ob_get_clean();
  [$asset,$article]=app(CurrentSite::class)->run($site,function()use($owner,$disk,$original,$site){
   $path='sites/'.$site->id.'/library/preview.png';$disk->put($path,$original);
   $asset=MediaAsset::create(['name'=>'Image','path'=>$path,'user_id'=>$owner->id]);
   $article=Article::create(['title'=>'Preview test','body'=>'Body','slug'=>'preview-test','status'=>'draft','category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'image_path'=>$path]);
   return [$asset,$article];
  });
  $root='http://'.$site->domain.'/newsroom';
  $url=$root.'/media/'.$asset->id.'/image?preview=360';
  $this->actingAs($owner);
  $res=$this->get($url)->assertOk()->assertHeader('Content-Type','image/webp');
  $etag=$res->headers->get('ETag');$this->assertNotEmpty($etag);
  $this->assertStringContainsString('private',$res->headers->get('Cache-Control'));
  $this->assertStringContainsString('no-cache',$res->headers->get('Cache-Control'));
  $file=$res->baseResponse->getFile()->getPathname();
  $info=getimagesize($file);$this->assertSame([360,240],array_slice($info,0,2));
  $this->assertSame($original,$disk->get($asset->path));
  $this->get($url,['If-None-Match'=>$etag])->assertStatus(304);
  $this->get($root.'/articles/'.$article->id.'/image?preview=160')->assertOk()->assertHeader('Content-Type','image/webp');
  $this->get($root.'/media/'.$asset->id.'/image?preview=999')->assertNotFound();
  $this->get($root.'/media/'.$asset->id.'/image')->assertOk();
  $this->get('http://'.$other->domain.'/newsroom/media/'.$asset->id.'/image?preview=360',['If-None-Match'=>$etag])->assertNotFound();
  $this->actingAs($writer)->get($url,['If-None-Match'=>$etag])->assertForbidden();
  $this->get($root.'/articles/'.$article->id.'/image?preview=160')->assertNotFound();
  touch($file,time()-15*86400);
  $this->assertSame(1,app(AdminImagePreview::class)->prune());
  $this->assertSame($original,$disk->get($asset->path));
 }
}
