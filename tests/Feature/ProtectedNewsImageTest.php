<?php
namespace Tests\Feature;
use App\Models\{Article,Category,MediaAsset,User,Website};
use App\Tenancy\CurrentSite;
use App\Editorial\NewsImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class ProtectedNewsImageTest extends TestCase{
 use RefreshDatabase;
 public function test_public_images_are_center_watermarked_files_not_originals():void{
  if(!extension_loaded('gd')||!function_exists('imagewebp'))$this->markTestSkipped('GD with WebP required.');
  $this->seed();$site=Website::firstOrFail();Storage::fake('local');$disk=Storage::disk('local');
  $owner=User::create(['name'=>'Editor','email'=>'watermark-owner@example.test','password'=>'password-123456']);
  $image=imagecreatetruecolor(800,600);imagefill($image,0,0,imagecolorallocate($image,35,70,100));ob_start();imagepng($image);$original=ob_get_clean();
  [$article,$asset]=app(CurrentSite::class)->run($site,function()use($owner,$disk,$original,$site){
   $path='sites/'.$site->id.'/library/news.png';$disk->put($path,$original);
   $asset=MediaAsset::create(['name'=>'Test image','user_id'=>$owner->id,'path'=>$path]);
   $article=Article::create(['title'=>'Watermark test','body'=>'Test story','slug'=>'watermark-test','status'=>'published','published_at'=>now()->subMinute(),'category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'image_path'=>$path,'inline_media'=>[['asset_id'=>$asset->id,'after'=>1]]]);
   return [$article,$asset];
  });
  $root='http://'.$site->domain.'/news/'.$article->slug;
  $this->get($root)->assertOk();
  $hero=$this->get($root.'/image')->assertOk()->assertHeader('Content-Type','image/webp')->baseResponse->getFile()->getPathname();
  $inline=$this->get($root.'/inline-image/'.$asset->id)->assertOk()->assertHeader('Content-Type','image/webp')->baseResponse->getFile()->getPathname();
  $this->assertSame($hero,$inline);$this->assertNotSame($disk->path($asset->path),$hero);
  $this->assertSame($original,$disk->get($asset->path));
  $this->assertNotSame($original,file_get_contents($hero));
  $decoded=imagecreatefromwebp($hero);$this->assertSame(800,imagesx($decoded));$this->assertSame(600,imagesy($decoded));
  // Corner stays essentially unchanged, while at least one central pixel changes.
  $delta=function($pixel){return abs((($pixel>>16)&255)-35)+abs((($pixel>>8)&255)-70)+abs(($pixel&255)-100);};
  $this->assertLessThan(12,$delta(imagecolorat($decoded,20,20)));
  $changed=false;for($y=200;$y<400;$y+=8)for($x=300;$x<500;$x+=8)if($delta(imagecolorat($decoded,$x,$y))>15)$changed=true;
  $this->assertTrue($changed);
  app(CurrentSite::class)->run($site,fn()=>$article->update(['status'=>'draft']));
  $this->get($root.'/image')->assertNotFound();$this->get($root.'/inline-image/'.$asset->id)->assertNotFound();
 }
 public function test_center_logo_respects_alpha():void{
  if(!extension_loaded('gd')||!function_exists('imagewebp'))$this->markTestSkipped('GD with WebP required.');
  $dir=sys_get_temp_dir().'/news-watermark-'.bin2hex(random_bytes(8));mkdir($dir);
  try{
   $base=imagecreatetruecolor(400,400);imagefill($base,0,0,imagecolorallocate($base,0,0,0));imagepng($base,$dir.'/base.png');
   $logo=imagecreatetruecolor(100,100);imagealphablending($logo,false);imagesavealpha($logo,true);imagefill($logo,0,0,imagecolorallocatealpha($logo,255,255,255,0));imagepng($logo,$dir.'/logo.png');
   $out=imagecreatefromstring(NewsImage::render($dir.'/base.png',$dir.'/logo.png'));$center=imagecolorat($out,200,200)&255;$corner=imagecolorat($out,10,10)&255;
   $this->assertLessThan(8,$corner);$this->assertGreaterThan(35,$center);$this->assertLessThan(65,$center);
  }finally{unlink($dir.'/base.png');unlink($dir.'/logo.png');rmdir($dir);}
 }

 public function test_remote_originals_remain_private_and_public_derivatives_are_watermarked():void{
  if(!extension_loaded('gd')||!function_exists('imagewebp'))$this->markTestSkipped('GD with WebP required.');
  $this->seed();$site=Website::firstOrFail();Storage::fake('local');Storage::fake('news_objects');config(['filesystems.news_media'=>'s3','filesystems.disks.news_objects.bucket'=>'test-private']);
  $owner=User::create(['name'=>'Editor','email'=>'object-owner@example.test','password'=>'password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $image=imagecreatetruecolor(400,300);imagefill($image,0,0,imagecolorallocate($image,10,30,80));ob_start();imagepng($image);$original=ob_get_clean();unset($image);
  [$article,$path]=app(CurrentSite::class)->run($site,function()use($owner,$original){
   $path=\App\Editorial\MediaObjects::newPath('articles','remote.png');\App\Editorial\MediaObjects::put($path,$original);
   $a=Article::create(['title'=>'Remote photograph','body'=>'Test story','slug'=>'remote-photograph','status'=>'published','published_at'=>now()->subMinute(),'category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'image_path'=>$path]);
   return [$a,$path];
  });
  Storage::disk('news_objects')->assertExists($path);Storage::disk('local')->assertMissing($path);
  $root='http://'.$site->domain.'/news/'.$article->slug;
  $hero=$this->get($root.'/image')->assertOk()->assertHeader('Content-Type','image/webp')->baseResponse->getFile()->getPathname();
  $this->assertNotSame($original,file_get_contents($hero));$this->assertSame($original,Storage::disk('news_objects')->get($path));
  $this->get('http://'.$site->domain.'/storage/'.$path)->assertNotFound();
  $disk=Storage::disk('local');$disk->makeDirectory('object-backup');
  $count=app(\App\Console\NewsObjectBackup::class)->backup($disk->path('object-backup'));
  $this->assertSame(1,$count);$this->assertSame($original,file_get_contents($disk->path('object-backup/'.$path)));
  Storage::disk('news_objects')->delete($path);
  $this->assertSame(1,app(\App\Console\NewsObjectBackup::class)->restore($disk->path('object-backup'),false));Storage::disk('news_objects')->assertMissing($path);
  $this->assertSame(1,app(\App\Console\NewsObjectBackup::class)->restore($disk->path('object-backup'),true));Storage::disk('news_objects')->assertExists($path);
 }
}
