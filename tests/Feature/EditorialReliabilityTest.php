<?php
namespace Tests\Feature;
use App\Models\{Article,Category,MediaAsset,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Password};
use Tests\TestCase;
class EditorialReliabilityTest extends TestCase{
 use RefreshDatabase;
 private function setupOwner():array{$this->seed();$site=Website::firstOrFail();$u=User::create(['name'=>'Owner','email'=>'reliability@example.test','password'=>'original-password-123']);$site->members()->attach($u->id,['role'=>'owner']);return [$site,$u,'http://'.$site->domain];}
 public function test_large_article_and_many_image_positions_are_accepted():void{
  [$site,$u,$url]=$this->setupOwner();[$cat,$asset]=app(CurrentSite::class)->run($site,fn()=>[Category::firstOrFail(),MediaAsset::create(['user_id'=>$u->id,'name'=>'Photo','path'=>'sites/'.$site->id.'/library/photo.webp'])]);
  $body=str_repeat("<p>Long article paragraph with editorial text.</p>",600);
  $rows=[];for($i=0;$i<12;$i++)$rows[]=['asset_id'=>$asset->id,'after'=>$i*20,'caption'=>'Photo '.$i];
  $this->actingAs($u)->post($url.'/newsroom/articles',['title'=>'Long article','body'=>$body,'body_format'=>'html','category_id'=>$cat->id,'status'=>'draft','structured_media'=>json_encode($rows)])->assertRedirect();
  $a=app(CurrentSite::class)->run($site,fn()=>Article::where('title','Long article')->firstOrFail());$this->assertGreaterThan(20000,strlen($a->body));$this->assertCount(12,$a->inline_media);$this->assertSame(220,$a->inline_media[11]['after']);
 }
 public function test_server_drafts_are_private_and_do_not_publish():void{
  [$site,$u,$url]=$this->setupOwner();$this->actingAs($u);
  $payload=['article_id'=>null,'draft'=>['rev'=>'0','values'=>[['title','Unsaved story'],['body','Draft text']]]];
  $this->postJson($url.'/newsroom/editor/autosave',$payload)->assertNoContent();
  $this->getJson($url.'/newsroom/editor/autosave')->assertOk()->assertJsonPath('draft.values.0.1','Unsaved story');
  $other=User::create(['name'=>'Other','email'=>'other-recovery@example.test','password'=>'other-password-123']);$site->members()->attach($other->id,['role'=>'editor']);$this->actingAs($other)->getJson($url.'/newsroom/editor/autosave')->assertOk()->assertJsonPath('draft',null);
  $this->assertDatabaseMissing('articles',['title'=>'Unsaved story']);$this->actingAs($u)->deleteJson($url.'/newsroom/editor/autosave')->assertNoContent();
 }
 public function test_password_reset_token_is_single_use():void{
  [$site,$u,$url]=$this->setupOwner();$token=Password::broker('users')->createToken($u);
  $data=['email'=>$u->email,'token'=>$token,'password'=>'replacement-password-123','password_confirmation'=>'replacement-password-123'];
  $this->post($url.'/reset-password',$data)->assertRedirect($url.'/login');
  $this->assertTrue(\Illuminate\Support\Facades\Hash::check($data['password'],$u->fresh()->password));
  $this->post($url.'/reset-password',$data)->assertSessionHasErrors('email');
 }
 public function test_newsletter_confirmation_and_unsubscribe_are_tenant_scoped():void{
  [$site,$u,$url]=$this->setupOwner();$token=str_repeat('a',64);$stop=str_repeat('b',64);$site->update(['newsletter_enabled'=>true]);
  DB::table('newsletter_subscribers')->insert(['website_id'=>$site->id,'email'=>'reader@example.test','language'=>'en','confirm_hash'=>hash('sha256',$token),'confirm_until'=>now()->addHour(),'unsubscribe_hash'=>hash('sha256',$stop),'created_at'=>now(),'updated_at'=>now()]);
  $this->get($url.'/newsletter/confirm/'.$token)->assertOk();$this->assertNull(DB::table('newsletter_subscribers')->value('confirmed_at'));
  $this->post($url.'/newsletter/confirm/'.$token)->assertOk()->assertSee('Subscription confirmed');$this->assertNotNull(DB::table('newsletter_subscribers')->value('confirmed_at'));
  $this->post($url.'/newsletter/unsubscribe/'.$stop)->assertOk();$this->assertNotNull(DB::table('newsletter_subscribers')->value('unsubscribed_at'));
  $this->get($url.'/robots.txt')->assertOk()->assertSee('Disallow: /');
 }
 public function test_source_edit_can_explicitly_retain_previous_translation():void{
  [$site,$u,$url]=$this->setupOwner();$a=app(CurrentSite::class)->run($site,function()use($u){
   $a=Article::create(['user_id'=>$u->id,'category_id'=>Category::firstOrFail()->id,'slug'=>'retained','title'=>'Original','body'=>'Initial','status'=>'published','published_at'=>now()->subMinute(),'revision'=>1]);
   $a->outputs()->create(['kind'=>'translation','source_hash'=>$a->sourceHash(),'payload'=>['title'=>'Old English','body'=>'Approved English text'],'approved_at'=>now()]);return $a;
  });
  $this->actingAs($u)->put($url.'/newsroom/articles/'.$a->id,['title'=>'Revised original','body'=>'New source text','status'=>'published','category_id'=>$a->category_id,'revision'=>1,'retain_translation'=>1])->assertRedirect();
  $this->get($url.'/en/news/retained')->assertOk()->assertSee('Old English')->assertSee('earlier approved English edition');
  $this->put($url.'/newsroom/articles/'.$a->id,['title'=>'Corrected original','body'=>'Correction','status'=>'published','category_id'=>$a->category_id,'revision'=>2])->assertRedirect();
  $this->get($url.'/en/news/retained')->assertNotFound();
 }
}