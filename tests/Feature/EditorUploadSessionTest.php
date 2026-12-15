<?php
namespace Tests\Feature;
use App\Models\{Article,Category,MediaAsset,Website,User};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
class EditorUploadSessionTest extends TestCase{
 use RefreshDatabase;
 private function setupStaff():array{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Owner','email'=>'upload-owner@example.test','password'=>'test-password-123456']);
  $writer=User::create(['name'=>'Contributor','email'=>'upload-writer@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($writer->id,['role'=>'contributor']);
  $category=app(CurrentSite::class)->run($site,fn()=>Category::firstOrFail());
  return [$site,$owner,$writer,$category];
 }
 private function image():UploadedFile{
  return UploadedFile::fake()->createWithContent('inline.webp',file_get_contents(public_path('images/lnn-round-logo.webp')));
 }
 public function test_editor_uploads_image_and_preserves_position_caption_and_credit():void{
  [$site,$owner,$writer,$cat]=$this->setupStaff();Storage::fake('local');
  $root='http://'.$site->domain;
  $this->actingAs($owner)->get($root.'/newsroom/articles/create')->assertOk()->assertSee('id="insert-inline-image"',false)->assertSee('id="editor-image-dialog"',false)->assertDontSee('Images between article paragraphs');
  $data=['category_id'=>$cat->id,'title'=>'Inline media article','body'=>"First paragraph.\n\nSecond paragraph.\n\nThird paragraph.",'status'=>'published','inline_media'=>[['file'=>$this->image(),'after'=>2,'caption'=>'Inline caption','caption_en'=>'English caption','credit'=>'Photographer','alt_text'=>'Sample photo']]];
  $this->post($root.'/newsroom/articles',$data)->assertRedirect();
  [$article,$asset]=app(CurrentSite::class)->run($site,function(){
   $article=Article::where('title','Inline media article')->firstOrFail();$asset=MediaAsset::findOrFail($article->inline_media[0]['asset_id']);
   $this->assertSame(2,$article->inline_media[0]['after']);$this->assertSame('English caption',$article->inline_media[0]['caption_en']);$this->assertSame('Photographer',$asset->credit);$this->assertSame('Sample photo',$asset->alt_text);
   return [$article,$asset];
  });
  Storage::disk('local')->assertExists($asset->path);
  $this->get($root.'/news/'.$article->slug)->assertOk()->assertSeeInOrder(['Second paragraph.','Inline caption','Third paragraph.'])->assertSee('Photographer');
  $this->get($root.'/news/'.$article->slug.'/inline-image/'.$asset->id)->assertStatus(extension_loaded('gd')&&function_exists('imagewebp')?200:503);
  $this->actingAs($writer)->post($root.'/newsroom/articles',array_replace($data,['status'=>'draft','inline_media'=>[['file'=>$this->image(),'after'=>1]]]))->assertForbidden();
 }
 public function test_images_can_be_saved_before_and_between_text_blocks():void{
  [$site,$owner,$writer,$cat]=$this->setupStaff();Storage::fake('local');
  $root='http://'.$site->domain;
  $this->actingAs($owner)->post($root.'/newsroom/articles',['category_id'=>$cat->id,'title'=>'Image positions','body_format'=>'html','body'=>'<p>Text above second image.</p><p>Text below second image.</p>','status'=>'published','inline_media'=>[
   ['file'=>$this->image(),'after'=>0,'caption'=>'First image caption'],
   ['file'=>$this->image(),'after'=>1,'caption'=>'Second image caption'],
  ]])->assertRedirect();
  $article=app(CurrentSite::class)->run($site,fn()=>Article::where('title','Image positions')->firstOrFail());
  $this->assertSame([0,1],array_column($article->inline_media,'after'));
  $this->get($root.'/news/'.$article->slug)->assertOk()->assertSeeInOrder(['First image caption','Text above second image.','Second image caption','Text below second image.']);
 }
 public function test_staff_actions_and_throttled_sign_in_work_without_recaptcha_keys():void{
  [$site,$owner,$writer,$cat]=$this->setupStaff();$root='http://'.$site->domain;
  // Keep this fixture deterministic: OAuth is unavailable for this publisher.
  $site->update(['integration_secrets'=>array_replace($site->integration_secrets??[],['google_enabled'=>false,'recaptcha_site_key'=>null,'recaptcha_secret_key'=>null])]);
  config(['reader.captcha_enabled'=>true,'reader.captcha_site_key'=>null,'reader.captcha_secret'=>null]);
  $this->post($root.'/login',['email'=>$owner->email,'password'=>'test-password-123456'])
   ->assertRedirect($root.'/newsroom')->assertSessionHas('publisher_session_site',$site->id);
  $this->assertAuthenticatedAs($owner,'web');
  $this->post($root.'/newsroom/articles',['category_id'=>$cat->id,'title'=>'Staff article','body'=>'Article text','status'=>'draft'])->assertRedirect();
  $this->post($root.'/newsroom/session/activity')->assertNoContent();
  $this->actingAs($writer)->post($root.'/newsroom/staff',['name'=>'Unauthorized'])->assertForbidden();
  $this->post($root.'/reader/auth/google')->assertRedirect($root.'/reader/login')->assertSessionHasErrors('login');
  $this->assertGuest('reader');
  $this->postJson($root.'/newsletter/subscribe',['email'=>'reader@example.test'])->assertStatus(503);
 }
 public function test_configured_recaptcha_still_protects_both_sign_in_routes():void{
  [$site,$owner]=$this->setupStaff();$root='http://'.$site->domain;
  $site->update(['integration_secrets'=>array_replace($site->integration_secrets??[],['recaptcha_site_key'=>'test-site','recaptcha_secret_key'=>'test-secret'])]);
  config(['reader.captcha_enabled'=>true]);
  $this->postJson($root.'/login',['email'=>$owner->email,'password'=>'test-password-123456'])->assertUnprocessable()->assertJsonValidationErrors('captcha');
  $this->assertGuest('web');
  $this->postJson($root.'/reader/auth/google')->assertUnprocessable()->assertJsonValidationErrors('captcha');
  $this->assertGuest('reader');
 }
}