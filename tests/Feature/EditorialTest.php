<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Organisation,Website,User,Licence,MediaAsset,Advertisement,EditorialEvent};
use App\Tenancy\CurrentSite;
use App\Editorial\ArticleText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
class EditorialTest extends TestCase {
 use RefreshDatabase;
 private function setupPublisher():array{
  $this->seed();$org=Organisation::firstOrFail();$site=$org->websites()->firstOrFail();
  $owner=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'testing-password-123']);
  $writer=User::create(['name'=>'Writer','email'=>'writer@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($writer->id,['role'=>'contributor']);
  $cat=app(CurrentSite::class)->run($site,fn()=>Category::firstOrFail());
  return [$site,$owner,$writer,$cat];
 }
 private function url(Website $site,string $path):string{return 'http://'.$site->domain.$path;}
 private function data(Category $cat,string $status='draft'):array{return ['title'=>'Editorial test','body'=>'Test body','status'=>$status,'category_id'=>$cat->id];}
 private function findArticle(Website $site):Article{return app(CurrentSite::class)->run($site,fn()=>Article::firstOrFail());}
 public function test_contributor_can_submit_but_not_publish_or_use_ai():void{
  [$site,$owner,$writer,$cat]=$this->setupPublisher();$url=$this->url($site,'/newsroom/articles');
  $this->actingAs($writer)->post($url,$this->data($cat,'published'))->assertSessionHasErrors('status');
  $this->post($url,$this->data($cat,'review'))->assertRedirect();$a=$this->findArticle($site);
  $this->get($this->url($site,'/news/'.$a->slug))->assertNotFound();
  $this->post($url.'/'.$a->id.'/ai/summary')->assertForbidden();
  $this->get($this->url($site,'/newsroom/staff'))->assertForbidden();
  $this->actingAs($owner)->put($url.'/'.$a->id,$this->data($cat,'published')+['revision'=>1])->assertRedirect();
  $this->get($this->url($site,'/news/'.$a->slug))->assertOk();
  $this->actingAs($writer)->put($url.'/'.$a->id,$this->data($cat)+['revision'=>2])->assertForbidden();
 }
 public function test_schedule_and_stale_revision():void{
  [$site,$owner,$writer,$cat]=$this->setupPublisher();$url=$this->url($site,'/newsroom/articles');
  $this->actingAs($owner)->post($url,$this->data($cat,'scheduled')+['scheduled_at'=>now()->addHour()->toDateTimeString()])->assertRedirect();
  $a=$this->findArticle($site);$this->get($this->url($site,'/news/'.$a->slug))->assertNotFound();
  $this->artisan('news:publish-due')->assertSuccessful();$this->get($this->url($site,'/news/'.$a->slug))->assertNotFound();
  $this->travel(2)->hours();$this->artisan('news:publish-due')->assertSuccessful();$this->get($this->url($site,'/news/'.$a->slug))->assertOk();
  $this->put($url.'/'.$a->id,$this->data($cat)+['revision'=>1])->assertStatus(409);
  $this->assertDatabaseHas('editorial_events',['article_id'=>$a->id,'action'=>'scheduled_publication']);
 }
 public function test_staff_and_category_management():void{
  [$site,$owner,$writer,$cat]=$this->setupPublisher();
  $this->actingAs($owner)->post($this->url($site,'/newsroom/categories'),['name_ne'=>'Test','name_en'=>'Test','slug'=>'test-category'])->assertRedirect();
  $this->assertDatabaseHas('categories',['website_id'=>$site->id,'slug'=>'test-category']);
  $this->post($this->url($site,'/newsroom/staff'),['name'=>'New editor','email'=>'new@example.test','password'=>'long-test-password-123','role'=>'editor'])->assertRedirect();
  $this->post($this->url($site,'/newsroom/staff/'.$writer->id),['role'=>'remove'])->assertRedirect();
  $this->actingAs($writer)->get($this->url($site,'/newsroom'))->assertForbidden();
 }
 public function test_ad_visibility_and_media_access():void{
  [$site,$owner,$writer,$cat]=$this->setupPublisher();Storage::fake('local');
  $path='sites/'.$site->id.'/library/test.png';Storage::disk('local')->put($path,'test');
  [$media,$ad]=app(CurrentSite::class)->run($site,function()use($owner,$path){
   $m=MediaAsset::create(['name'=>'Banner','path'=>$path,'user_id'=>$owner->id]);
   $a=Advertisement::create(['name'=>'Campaign','media_asset_id'=>$m->id,'placement'=>'home_top','destination'=>'https://example.com','active'=>true,'starts_at'=>now()->addHour()]);
   return [$m,$a];
  });
  $this->get($this->url($site,'/advertisements/'.$ad->id.'/image'))->assertNotFound();
  $this->actingAs($writer)->get($this->url($site,'/newsroom/media/'.$media->id.'/image'))->assertForbidden();
  $this->travel(2)->hours();
  app(CurrentSite::class)->run($site,fn()=>Article::create(['user_id'=>$owner->id,'category_id'=>$cat->id,'slug'=>'ad-home-story','title'=>'Published news','body'=>'Published article for homepage advertising','status'=>'published','published_at'=>now()->subMinute()]));
  $this->get($this->url($site,'/'))->assertOk()->assertSee('data-ad-slot="home_top"',false)->assertSee('विज्ञापन')->assertDontSee('1200 × 120 px');
  $this->get($this->url($site,'/advertisements/'.$ad->id.'/image'))->assertOk();
 }
 public function test_markdown_disallows_raw_html_and_unsafe_links():void{
  $html=ArticleText::html('**Headline** <script>alert(1)</script> [bad](javascript:alert(1)) ![x](https://example.com/x.png)');
  $this->assertStringContainsString('<strong>Headline</strong>',$html);
  $this->assertStringNotContainsString('<script>',$html);
  $this->assertStringNotContainsString('href="javascript:',$html);
  $this->assertStringNotContainsString('<img',$html);
 }
 public function test_animated_gif_banner_upload_and_serving_preserve_original_bytes():void{
  [$site,$owner,$writer,$cat]=$this->setupPublisher();
  $bytes=base64_decode('R0lGODlhDAAMAIEAAP8AAAAAAAAAAAAAACH/C05FVFNDQVBFMi4wAwEAAAAh+QQAFAAAACwAAAAADAAMAAAIFgABCBxIsKDBgwgTKlzIsKHDhxARBgQAIfkEARQAAQAsAAAAAAwADACBAAD/AAAAAAAAAAAACBYAAQgcSLCgwYMIEypcyLChw4cQEQYEADs=',true);
  foreach(['local','s3'] as $mode){
   Storage::fake('local');Storage::fake('news_objects');
   config(['filesystems.news_media'=>$mode,'filesystems.disks.news_objects.bucket'=>$mode==='s3'?'test-private':null]);
   $upload=\Illuminate\Http\UploadedFile::fake()->createWithContent('animated-banner.gif',$bytes);
   $this->actingAs($owner)->post($this->url($site,'/newsroom/media'),['image'=>$upload,'name'=>'Animated '.$mode])->assertRedirect()->assertSessionHasNoErrors();
   $asset=app(CurrentSite::class)->run($site,fn()=>MediaAsset::where('name','Animated '.$mode)->sole());
   $this->assertStringEndsWith('.gif',$asset->path);
   $disk=Storage::disk($mode==='s3'?'news_objects':'local');
   $this->assertSame($bytes,$disk->get($asset->path));
   $preview=$this->get($this->url($site,'/newsroom/media/'.$asset->id.'/image'))->assertOk()->assertHeader('Content-Type','image/gif');
   if($mode==='s3')$this->assertSame($bytes,$preview->streamedContent());
   else $this->assertSame($bytes,file_get_contents($preview->baseResponse->getFile()->getPathname()));
   $this->post($this->url($site,'/newsroom/advertisements'),['name'=>'GIF campaign '.$mode,'media_asset_id'=>$asset->id,'placement'=>'home_top','destination'=>'https://example.com','starts_at'=>now()->subMinute()->toDateTimeString(),'active'=>1])->assertRedirect()->assertSessionHasNoErrors();
   $ad=app(CurrentSite::class)->run($site,fn()=>Advertisement::where('name','GIF campaign '.$mode)->sole());
   $public=$this->get($this->url($site,'/advertisements/'.$ad->id.'/image'))->assertOk()->assertHeader('Content-Type','image/gif')->assertHeader('X-Content-Type-Options','nosniff');
   if($mode==='s3')$this->assertSame($bytes,$public->streamedContent());
   else $this->assertSame($bytes,file_get_contents($public->baseResponse->getFile()->getPathname()));
   app(CurrentSite::class)->run($site,fn()=>$ad->update(['active'=>false]));
   $this->get($this->url($site,'/advertisements/'.$ad->id.'/image'))->assertNotFound();
  }
 }

 public function test_media_upload_accepts_ten_megabytes_and_returns_json_confirmation():void{
  [$site,$owner,$writer,$cat]=$this->setupPublisher();Storage::fake('local');
  $url=$this->url($site,'/newsroom/media');
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('up to 10 MB')->assertSee('data-upload-progress',false);
  $file=\Illuminate\Http\UploadedFile::fake()->image('banner.png',300,120)->size(10240);
  $this->post($url,['image'=>$file,'name'=>'Maximum size'],['Accept'=>'application/json'])->assertCreated()->assertJsonPath('uploaded',true)->assertJsonPath('redirect','/newsroom/media');
  $this->assertDatabaseHas('media_assets',['website_id'=>$site->id,'name'=>'Maximum size']);
  $tooLarge=\Illuminate\Http\UploadedFile::fake()->image('oversize.png',300,120)->size(10241);
  $this->post($url,['image'=>$tooLarge,'name'=>'Too large'],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');
  $this->assertDatabaseMissing('media_assets',['website_id'=>$site->id,'name'=>'Too large']);
 }


 public function test_optimisation_status_is_batched_owner_only_and_tenant_scoped():void{
  [$site,$owner,$writer]=$this->setupPublisher();Storage::fake('local');
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other ads','domain'=>'other-ad-status.example.test','active'=>true]);
  $create=function($publisher)use($owner){
   return app(CurrentSite::class)->run($publisher,function()use($publisher,$owner){
    $asset=MediaAsset::create(['name'=>'Creative','path'=>'sites/'.$publisher->id.'/library/test.gif','user_id'=>$owner->id]);
    return Advertisement::create(['name'=>'Campaign','media_asset_id'=>$asset->id,'placement'=>'home_top','destination'=>'https://example.com','active'=>false,'starts_at'=>now()]);
   });
  };
  $ad=$create($site);$foreign=$create($other);
  $url=$this->url($site,'/newsroom/advertisements/optimisation-status').'?'.http_build_query(['ids'=>[$ad->id,$foreign->id]]);
  $this->actingAs($writer)->getJson($url)->assertForbidden();
  $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonPath('statuses.'.$ad->id.'.status','Pending')->assertJsonCount(1,'statuses');
  $this->getJson($this->url($site,'/newsroom/advertisements/optimisation-status'))->assertUnprocessable();
  $this->get($this->url($site,'/newsroom/advertisements'))->assertOk()->assertSee('data-optimisation-id="'.$ad->id.'"',false)->assertSee('data-optimisation-indicator',false);
  $this->get($this->url($site,'/newsroom/advertisements/'.$ad->id.'/edit'))->assertOk()->assertSee('data-ad-busy',false);
 }
}
