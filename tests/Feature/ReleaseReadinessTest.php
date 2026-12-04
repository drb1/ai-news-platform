<?php
namespace Tests\Feature;
use App\Models\{Article,Category,Website,User,Organisation,ReaderAccount,ReaderComment,MediaAsset};
use App\Tenancy\CurrentSite;
use App\Security\PlatformTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt,Storage};
use Tests\TestCase;

final class ReleaseReadinessTest extends TestCase{
 use RefreshDatabase;
 public function test_authenticator_enrollment_is_required_and_codes_cannot_be_replayed():void{
  config(['lnn.platform_mfa_required'=>true,'reader.captcha_enabled'=>true,'reader.captcha_site_key'=>'test-site','reader.captcha_secret'=>'test-secret']);$this->seed();
  \Illuminate\Support\Facades\Http::fake(['https://www.google.com/recaptcha/api/siteverify'=>\Illuminate\Support\Facades\Http::response(['success'=>true,'action'=>'form_submit','hostname'=>'localhost','score'=>0.9])]);
  $u=User::create(['name'=>'Operator','email'=>'release-mfa@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $base='http://localhost/platform-admin';
  $this->get($base.'/login')->assertOk()->assertSee('name="recaptcha-site-key" content="test-site"',false)->assertSee('/js/form-captcha.js?v=2',false)->assertDontSee("@include('themes.captcha')",false);
  $this->post($base.'/login',['email'=>$u->email,'password'=>'test-password-123456','_recaptcha'=>'test-token'])->assertRedirect($base.'/mfa');
  $this->get($base)->assertRedirect($base.'/mfa');
  $this->get($base.'/mfa')->assertOk()->assertSee('Setup key:')->assertDontSee('recaptcha-site-key',false)->assertDontSee('form-captcha.js',false);
  $secret=Crypt::decryptString(session('platform.enrollment'));
  $code=PlatformTotp::code($secret,intdiv(now()->timestamp,30));
  $this->post($base.'/mfa',['password'=>'test-password-123456','code'=>$code])->assertRedirect($base);
  $this->get($base)->assertOk();
  $this->assertSame($secret,$u->fresh()->platform_totp_secret);
  $this->assertNotSame($secret,$u->fresh()->getRawOriginal('platform_totp_secret'));
  $this->post($base.'/logout')->assertRedirect();
  $this->post($base.'/login',['email'=>$u->email,'password'=>'test-password-123456','_recaptcha'=>'second-test-token'])->assertRedirect($base.'/mfa');
  $this->post($base.'/mfa',['password'=>'test-password-123456','code'=>$code])->assertSessionHasErrors('code');
  $this->get($base)->assertRedirect($base.'/mfa');
  \Illuminate\Support\Facades\Http::assertSentCount(2);
 }
 public function test_explicit_mfa_disable_overrides_production_default():void{
  $original=$this->app->environment();
  try{
   $this->app->instance('env','production');
   config(['lnn.platform_mfa_required'=>null]);$this->assertTrue(PlatformTotp::required());
   config(['lnn.platform_mfa_required'=>false]);$this->assertFalse(PlatformTotp::required());
   config(['lnn.platform_mfa_required'=>true]);$this->assertTrue(PlatformTotp::required());
  }finally{$this->app->instance('env',$original);}
 }
 public function test_disabled_mfa_skips_challenge_even_for_enrolled_administrator():void{
  $this->seed();config(['lnn.platform_mfa_required'=>false,'reader.captcha_enabled'=>true,'reader.captcha_site_key'=>'test-site','reader.captcha_secret'=>'test-secret']);
  \Illuminate\Support\Facades\Http::fake(['https://www.google.com/recaptcha/api/siteverify'=>\Illuminate\Support\Facades\Http::response(['success'=>true,'action'=>'form_submit','hostname'=>'localhost','score'=>0.9])]);
  $u=User::create(['name'=>'Operator','email'=>'mfa-disabled@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $secret=PlatformTotp::secret();$u->forceFill(['platform_totp_secret'=>$secret])->save();
  $base='http://localhost/platform-admin';
  $this->post($base.'/login',['email'=>$u->email,'password'=>'test-password-123456'])->assertSessionHasErrors('captcha');
  $this->post($base.'/login',['email'=>$u->email,'password'=>'test-password-123456','_recaptcha'=>'test-token'])->assertRedirect($base);
  $this->get($base)->assertOk();
  $this->get($base.'/mfa')->assertRedirect($base);
  $this->post($base.'/mfa')->assertRedirect($base);
  $this->assertSame($secret,$u->fresh()->platform_totp_secret);
  \Illuminate\Support\Facades\Http::assertSentCount(1);
 }
 public function test_totp_matches_rfc_vector():void{
  $this->assertSame('287082',PlatformTotp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',1));
 }
 public function test_import_dry_run_duplicate_prevention_and_isolation():void{
  $this->seed();$site=Website::firstOrFail();$u=User::create(['name'=>'Owner','email'=>'import-owner@example.test','password'=>'test-password-123456']);
  $site->members()->attach($u->id,['role'=>'owner']);
  Storage::fake('local');$dir=sys_get_temp_dir().'/news-import-'.bin2hex(random_bytes(6));mkdir($dir,0700);
  try{
   $row=['legacy_id'=>123,'slug'=>'legacy-example','title'=>'Original title','body'=>'<p>Original body</p><script>bad()</script>','body_format'=>'html','source_language'=>'en','category_slug'=>'legacy','category_ne'=>'समाचार','category_en'=>'News','published_at'=>'2025-05-01T10:00:00+01:00','author_name'=>'Original author','views'=>12];
   file_put_contents($dir.'/export.json',json_encode(['version'=>1,'articles'=>[$row]]));
   $options=['--domain'=>$site->domain,'--owner'=>$u->email,'--manifest'=>$dir.'/export.json','--media-root'=>$dir];
   $this->artisan('news:import-legacy',$options)->assertExitCode(0);
   $this->assertDatabaseMissing('articles',['legacy_id'=>123]);
   $this->artisan('news:import-legacy',$options+['--execute'=>true])->assertExitCode(0);
   $this->artisan('news:import-legacy',$options+['--execute'=>true])->assertExitCode(0);
   $a=app(CurrentSite::class)->run($site,fn()=>Article::where('legacy_id',123)->sole());
   $this->assertSame('draft',$a->status);$this->assertSame('2025-05-01 09:00:00',$a->published_at->utc()->format('Y-m-d H:i:s'));
   $this->assertStringNotContainsString('<script>',$a->body);$this->assertEquals(12,$a->views);
   $this->artisan('news:import-legacy',$options+['--publish'=>true,'--execute'=>true])->assertExitCode(1);
   $org=Organisation::create(['name'=>'Other','slug'=>'other-import']);$other=Website::create(['organisation_id'=>$org->id,'name'=>'Other','domain'=>'other-import.example.test']);
   $this->artisan('news:import-legacy',array_replace($options,['--domain'=>$other->domain,'--execute'=>true]))->assertExitCode(1);
   $this->assertDatabaseMissing('articles',['website_id'=>$other->id,'legacy_id'=>123]);
  }finally{unlink($dir.'/export.json');rmdir($dir);}
 }
 public function test_cross_tenant_reader_and_media_endpoints_fail_closed():void{
  $this->seed();$a=Website::firstOrFail();$org=Organisation::create(['name'=>'Foreign','slug'=>'foreign-release']);$b=Website::create(['organisation_id'=>$org->id,'name'=>'Foreign','domain'=>'foreign-release.example.test','active'=>true]);
  $u=User::create(['name'=>'Editor','email'=>'isolation@example.test','password'=>'test-password-123456']);
  $a->members()->attach($u->id,['role'=>'owner']);
  [$article,$asset,$reader,$comment]=app(CurrentSite::class)->run($b,function()use($u){
   $cat=Category::create(['slug'=>'news','name_ne'=>'News','name_en'=>'News']);
   $article=Article::create(['user_id'=>$u->id,'category_id'=>$cat->id,'title'=>'Foreign confidential','slug'=>'foreign-confidential','body'=>'Foreign body','status'=>'published','published_at'=>now()->subMinute()]);
   $asset=MediaAsset::create(['user_id'=>$u->id,'name'=>'Foreign media','path'=>'foreign.jpg']);
   $reader=ReaderAccount::create(['provider'=>'google','provider_subject'=>'foreign-release','name'=>'Foreign reader']);
   $comment=ReaderComment::create(['article_id'=>$article->id,'reader_account_id'=>$reader->id,'body'=>'Foreign comment','status'=>'approved']);
   return [$article,$asset,$reader,$comment];
  });
  $base='http://'.$a->domain;
  $this->get($base.'/news/'.$article->slug.'/audio?edition=en')->assertNotFound();
  $this->get($base.'/news/'.$article->slug.'/inline-image/'.$asset->id)->assertNotFound();
  $this->actingAs($u)->get($base.'/newsroom/articles/'.$article->id.'/edit')->assertNotFound();
  $this->post($base.'/newsroom/comments/'.$comment->id,['status'=>'rejected'])->assertNotFound();
  $this->assertDatabaseHas('reader_comments',['id'=>$comment->id,'status'=>'approved']);
  $this->assertDatabaseHas('articles',['id'=>$article->id,'website_id'=>$b->id]);
  $this->assertNull(app(CurrentSite::class)->run($a,fn()=>MediaAsset::find($asset->id)));
 }
}
