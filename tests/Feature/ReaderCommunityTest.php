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
 public function test_public_reader_pages_do_not_include_staff_inactivity_and_missing_captcha_still_blocks_comments():void{
  [$site,$article,$reader]=$this->fixtures();$root='http://'.$site->domain;
  $this->actingAs($reader,'reader')->get($root.'/news/'.$article->slug)->assertOk()->assertDontSee('session-activity-url');
  config(['reader.captcha_enabled'=>true,'reader.captcha_site_key'=>null,'reader.captcha_secret'=>null]);
  $this->postJson($root.'/news/'.$article->id.'/comments',['body'=>'No CAPTCHA'])->assertStatus(503);
  $this->post($root.'/reader/logout')->assertRedirect();
  $this->assertGuest('reader');
 }
 public function test_recaptcha_rejects_bad_hostname_and_missing_token():void{
  [$site,$article,$reader]=$this->fixtures();config(['reader.captcha_enabled'=>true,'reader.captcha_site_key'=>'test-site','reader.captcha_secret'=>'test-secret']);
  $this->actingAs($reader,'reader');$url='http://'.$site->domain.'/news/'.$article->id.'/comments';
  $this->postJson($url,['body'=>'Spam'])->assertUnprocessable();
  Http::fake(['https://www.google.com/recaptcha/api/siteverify'=>Http::response(['success'=>true,'action'=>'comment','hostname'=>'wrong.example','score'=>0.9])]);
  $this->postJson($url,['body'=>'Spam','_recaptcha'=>'bad-token'])->assertUnprocessable();
  $this->assertDatabaseCount('reader_comments',0);
 }

 public function test_clean_screening_publishes_flagged_comments_stay_pending_and_reactions_toggle():void{
  [$site,$article,$reader]=$this->fixtures();config(['lnn.openai_key'=>'test-key','mail.default'=>'smtp']);
  \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()->withArgs(fn($body,$callback)=>str_contains($body,'/newsroom/comments?status=pending')&&is_callable($callback));
  $owner=User::create(['name'=>'Owner','email'=>'moderator@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $root='http://'.$site->domain.'/news/'.$article->id.'/comments';
  Http::fake(['https://api.openai.com/v1/moderations'=>Http::sequence()->push(['results'=>[['flagged'=>false,'categories'=>[]]]])->push(['results'=>[['flagged'=>false,'categories'=>[]]]])->push(['results'=>[['flagged'=>true,'categories'=>['harassment'=>true]]]])]);
  $this->actingAs($reader,'reader')->post($root,['body'=>'Useful article'])->assertRedirect()->assertSessionMissing('reader_notice');
  $clean=app(CurrentSite::class)->run($site,fn()=>ReaderComment::firstOrFail());
  $this->assertDatabaseHas('reader_comments',['id'=>$clean->id,'status'=>'approved']);
  $url=$root.'/'.$clean->id.'/reaction';
  $this->postJson($url,['reaction'=>'like'])->assertOk()->assertJson(['likes'=>1,'dislikes'=>0]);
  $this->postJson($url,['reaction'=>'dislike'])->assertOk()->assertJson(['likes'=>0,'dislikes'=>1]);
  $this->postJson($url,['reaction'=>'dislike'])->assertOk()->assertJson(['likes'=>0,'dislikes'=>0]);
  $this->post($root,['body'=>'A useful reply','parent_id'=>$clean->id])->assertRedirect()->assertSessionMissing('reader_notice');
  $this->assertDatabaseHas('reader_comments',['parent_id'=>$clean->id,'body'=>'A useful reply','status'=>'approved']);
  $this->post($root,['body'=>'Flagged test fixture','parent_id'=>$clean->id])->assertRedirect()->assertSessionHas('reader_notice');
  $reply=app(CurrentSite::class)->run($site,fn()=>ReaderComment::where('parent_id',$clean->id)->where('body','Flagged test fixture')->firstOrFail());
  $this->assertDatabaseHas('reader_comments',['id'=>$reply->id,'status'=>'pending']);
  $this->assertNotNull($reply->review_notified_at);
  $this->get('http://'.$site->domain.'/news/'.$article->slug)->assertSee('A useful reply')->assertDontSee('Flagged test fixture');
  $this->postJson($root.'/'.$reply->id.'/reaction',['reaction'=>'like'])->assertNotFound();
 }
 public function test_demo_count_stops_after_twenty_four_hours():void{
  $a=new Article(['published_at'=>now()->subMinutes(10)]);
  $this->assertSame(70,\App\Http\Controllers\ReaderCommunityController::demoShareCount($a));
  $a->published_at=now()->subDays(2);
  $this->assertSame(2930,\App\Http\Controllers\ReaderCommunityController::demoShareCount($a));
 }

 public function test_discussion_limits_are_per_reader_and_keep_reply_text():void{
  [$site,$article,$reader]=$this->fixtures();config(['lnn.openai_key'=>'test-key']);
  Http::fake(['https://api.openai.com/v1/moderations'=>Http::response(['results'=>[['flagged'=>false,'categories'=>[]]]])]);
  $url='http://'.$site->domain.'/news/'.$article->id.'/comments';
  $page='http://'.$site->domain.'/news/'.$article->slug;
  $this->actingAs($reader,'reader');
  for($i=0;$i<12;$i++)$this->post($url,['body'=>'Comment '.$i])->assertRedirect()->assertSessionMissing('reader_rate_notice');
  $this->postJson($url,['body'=>'Extra comment'])->assertStatus(429)->assertJsonStructure(['message','retry_after']);
  $parent=app(CurrentSite::class)->run($site,fn()=>ReaderComment::firstOrFail());
  $this->from($page)->post($url,['body'=>'Retained reply','parent_id'=>$parent->id])->assertRedirect($page)->assertSessionHas('reader_rate_notice')->assertSessionHasInput('body','Retained reply');
  $this->assertDatabaseCount('reader_comments',12);
  $other=app(CurrentSite::class)->run($site,fn()=>ReaderAccount::create(['provider'=>'google','provider_subject'=>'different-reader','name'=>'Other reader']));
  $this->actingAs($other,'reader')->post($url,['body'=>'Different reader reply','parent_id'=>$parent->id])->assertRedirect();
  $this->assertDatabaseCount('reader_comments',13);
 }
}
