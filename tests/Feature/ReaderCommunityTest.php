<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Website,User,ReaderAccount,ReaderComment,MediaAsset};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class ReaderCommunityTest extends TestCase{
 use RefreshDatabase;
 private function fixtures():array{
  $this->seed();$site=Website::firstOrFail();$user=User::create(['name'=>'Writer','email'=>'community-writer@example.test','password'=>'password-123456']);
  [$article,$reader]=app(CurrentSite::class)->run($site,function()use($user){
   $cat=Category::firstOrFail();$media=MediaAsset::create(['user_id'=>$user->id,'name'=>'Inline sample','path'=>'inline.jpg']);
   $article=Article::create(['category_id'=>$cat->id,'user_id'=>$user->id,'title'=>'Community test','slug'=>'community-test','body'=>"First paragraph.\n\nSecond paragraph.\n\nThird paragraph.",'status'=>'published','published_at'=>now()->subMinute(),'inline_media'=>[['asset_id'=>$media->id,'after'=>2,'caption'=>'Inline caption']]]);
   $reader=ReaderAccount::create(['provider'=>'google','provider_subject'=>'test-subject','name'=>'Reader']);
   return [$article,$reader];
  });return [$site,$article,$reader];
 }
 public function test_reader_comments_are_private_until_approved_and_share_actions_are_real():void{
  [$site,$article,$reader]=$this->fixtures();$root='http://'.$site->domain;
  $this->get($root.'/news/'.$article->slug)->assertOk()->assertSee('Inline caption')->assertSee('reader/login',false)->assertDontSee('Demo simulation');
  $this->post($root.'/news/'.$article->id.'/comments',['body'=>'Guest comment'])->assertForbidden();
  $this->actingAs($reader,'reader')->post($root.'/news/'.$article->id.'/comments',['body'=>'Reader comment pending'])->assertRedirect();
  $this->assertDatabaseHas('reader_comments',['article_id'=>$article->id,'status'=>'pending']);
  $this->get($root.'/news/'.$article->slug)->assertOk()->assertDontSee('Reader comment pending');
  app(CurrentSite::class)->run($site,fn()=>ReaderComment::firstOrFail()->update(['status'=>'approved']));
  $this->get($root.'/news/'.$article->slug)->assertOk()->assertSee('Reader comment pending');
  $this->postJson($root.'/news/'.$article->id.'/share')->assertOk()->assertJson(['count'=>1]);
  $this->postJson($root.'/news/'.$article->id.'/share')->assertOk()->assertJson(['count'=>1]);
 }
 public function test_recaptcha_rejects_bad_hostname_and_missing_token():void{
  [$site,$article,$reader]=$this->fixtures();config(['reader.captcha_enabled'=>true,'reader.captcha_site_key'=>'test-site','reader.captcha_secret'=>'test-secret']);
  $this->actingAs($reader,'reader');$url='http://'.$site->domain.'/news/'.$article->id.'/comments';
  $this->postJson($url,['body'=>'Spam'])->assertUnprocessable();
  Http::fake(['https://www.google.com/recaptcha/api/siteverify'=>Http::response(['success'=>true,'action'=>'comment','hostname'=>'wrong.example','score'=>0.9])]);
  $this->postJson($url,['body'=>'Spam','_recaptcha'=>'bad-token'])->assertUnprocessable();
  $this->assertDatabaseCount('reader_comments',0);
 }
}