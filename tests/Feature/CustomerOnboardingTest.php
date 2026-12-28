<?php
namespace Tests\Feature;
use App\Models\CustomerAccount;
use App\Commercial\CustomerSession;
use App\Security\PlatformTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,DB,Hash,Crypt};
use Tests\TestCase;
final class CustomerOnboardingTest extends TestCase{
 use RefreshDatabase;
 private const ROOT='http://localhost/platform-admin/customer';
 public function test_registration_requires_email_and_recipient_controls_password():void{
  config(['commercial.registration_enabled'=>false,'mail.default'=>'array','reader.captcha_enabled'=>false]);
  $this->get(self::ROOT.'/register')->assertNotFound();
  config(['commercial.registration_enabled'=>true]);
  $this->post(self::ROOT.'/register',['name'=>'Client','email'=>'Client@example.test','password'=>'initial-password-123','password_confirmation'=>'initial-password-123'])->assertRedirect(self::ROOT.'/security/verify');
  $a=CustomerAccount::where('email','client@example.test')->firstOrFail();
  $this->assertTrue($a->verification_required);$this->assertNull($a->email_verified_at);
  $this->assertDatabaseCount('customer_security_tokens',1);
  $this->post(self::ROOT.'/login',['email'=>$a->email,'password'=>'initial-password-123'])->assertRedirect(self::ROOT.'/security/verify');
  $code=str_repeat('a',64);DB::table('customer_security_tokens')->where('customer_account_id',$a->id)->update(['digest'=>hash('sha256',$code)]);
  config(['reader.captcha_enabled'=>true,'reader.captcha_site_key'=>'test-site','reader.captcha_secret'=>'test-secret']);
  $this->postJson(self::ROOT.'/security/verify/send',['email'=>$a->email])->assertUnprocessable()->assertJsonValidationErrors('captcha');
  $this->post(self::ROOT.'/security/verify',['code'=>str_repeat('b',64),'password'=>'recipient-password-456','password_confirmation'=>'recipient-password-456'])->assertSessionHasErrors('code');
  $this->assertNull($a->fresh()->email_verified_at);
  $data=['code'=>$code,'password'=>'recipient-password-456','password_confirmation'=>'recipient-password-456'];
  $this->post(self::ROOT.'/security/verify',$data)->assertRedirect(self::ROOT.'/login');
  $this->assertTrue(Hash::check('recipient-password-456',$a->fresh()->password));
  $this->assertNotNull($a->fresh()->email_verified_at);
  $this->post(self::ROOT.'/security/verify',$data)->assertSessionHasErrors('code');
  $this->assertDatabaseCount('customer_security_tokens',0);
  config(['reader.captcha_enabled'=>false]);
  $this->post(self::ROOT.'/login',['email'=>$a->email,'password'=>'recipient-password-456'])->assertRedirect(self::ROOT);
  $this->get(self::ROOT)->assertOk();
 }
 public function test_mfa_enrollment_replay_and_recovery_preserve_authenticator():void{
  $this->freezeTime();$a=CustomerAccount::create(['name'=>'Client','email'=>'mfa@example.test','password'=>'original-password-123']);
  $this->actingAs($a,'customer')->get(self::ROOT.'/mfa')->assertOk();
  $oldMarker=session(CustomerSession::KEY);$oldVersion=$a->session_version;
  $secret=Crypt::decryptString(session('customer_enrollment'));$code=PlatformTotp::code($secret,intdiv(now()->timestamp,30));
  $this->post(self::ROOT.'/mfa',['code'=>$code,'password'=>'original-password-123','action'=>'verify'])->assertRedirect(self::ROOT);
  $this->assertSame($secret,$a->fresh()->totp_secret);
  $this->assertNotSame($oldMarker,session(CustomerSession::KEY));
  $this->assertSame(0,app(CustomerSession::class)->remaining($oldMarker,$a->id,$oldVersion));
  $this->assertGreaterThan(0,app(CustomerSession::class)->remaining(session(CustomerSession::KEY),$a->id,$a->fresh()->session_version));
  Auth::forgetGuards();$this->actingAs($a->fresh(),'customer')->withSession(['customer_mfa'=>null]);
  $this->get(self::ROOT)->assertRedirect(self::ROOT.'/mfa');
  $this->post(self::ROOT.'/mfa',['code'=>$code,'password'=>'original-password-123','action'=>'verify'])->assertSessionHasErrors('code');
  $this->travel(31)->seconds();$new=PlatformTotp::code($secret,intdiv(now()->timestamp,30));
  $this->post(self::ROOT.'/mfa',['code'=>$new,'password'=>'original-password-123','action'=>'verify'])->assertRedirect(self::ROOT);
  $this->get(self::ROOT)->assertOk();
  $token=str_repeat('b',64);DB::table('customer_security_tokens')->insert(['customer_account_id'=>$a->id,'purpose'=>'reset','digest'=>hash('sha256',$token),'expires_at'=>now()->addHour()]);
  $this->post(self::ROOT.'/security/reset',['code'=>$token,'password'=>'replacement-password-123','password_confirmation'=>'replacement-password-123'])->assertRedirect(self::ROOT.'/login');
  $this->assertSame($secret,$a->fresh()->totp_secret);
  $this->assertTrue(Hash::check('replacement-password-123',$a->fresh()->password));
 }
}
