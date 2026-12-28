<?php
namespace Tests\Feature;

use App\Models\{Organisation,Plan,PlatformAudit,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,Hash};
use Tests\TestCase;

final class PublisherOwnerAccountTest extends TestCase {
 use RefreshDatabase;
 private function provision(array $owner=[]):array{
  config(['lnn.public_host'=>'platform.example.test','lnn.platform_host'=>'admin.example.test','lnn.publisher_base_domain'=>'sites.example.test','mail.default'=>'array']);
  $this->artisan('platform:initialize')->assertSuccessful();
  $operator=User::create(['name'=>'Operator','email'=>'operator@example.test','password'=>'operator-password-123','role'=>'platform_admin']);
  $this->actingAs($operator,'platform');
  $root='https://admin.example.test/platform-admin';
  $this->post($root.'/organisations',['name'=>'Publisher','slug'=>'publisher','plan_id'=>Plan::where('code','essential')->where('active',true)->sole()->id,'kind'=>'complimentary']+$owner)->assertRedirect()->assertSessionHasNoErrors();
  $org=Organisation::where('slug','publisher')->firstOrFail();
  $site=$org->websites()->firstOrFail();
  $this->post($root.'/organisations/'.$org->id.'/sites/'.$site->id.'/status',['active'=>1,'verified'=>1])->assertRedirect();
  return [$org,$site,$root.'/organisations/'.$org->id.'/sites/'.$site->id,$operator];
 }
 public function test_existing_publisher_owner_can_be_assigned_and_managed():void{
  [$org,$site,$url]=$this->provision();
  $this->post($url.'/owner',['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123'])->assertRedirect()->assertSessionHasNoErrors();
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  $this->assertTrue(Hash::check('temporary-password-123',$owner->password));
  $this->assertTrue($owner->must_change_password);
  $this->assertFalse($owner->password_setup_pending);
  $manage=$url.'/owners/'.$owner->id;
  $this->post($manage,['action'=>'suspend'])->assertRedirect();
  $this->assertNotNull($owner->fresh()->suspended_at);
  $this->assertSame(1,$owner->fresh()->session_version);
  $this->post($manage,['action'=>'restore'])->assertRedirect();
  $this->assertNull($owner->fresh()->suspended_at);
  $this->post($manage,['action'=>'password','password'=>'replacement-password-123','password_confirmation'=>'replacement-password-123'])->assertRedirect()->assertSessionHasNoErrors();
  $this->assertTrue(Hash::check('replacement-password-123',$owner->fresh()->password));
  $this->post($manage,['action'=>'revoke'])->assertRedirect();
  $this->assertSame(4,$owner->fresh()->session_version);
  $this->assertTrue(PlatformAudit::where('action','owner.password')->where('subject_id',$owner->id)->exists());
  $this->assertStringNotContainsString('replacement-password-123',PlatformAudit::all()->toJson());
 }
 public function test_manual_owner_must_change_password_and_revoked_session_cannot_access_newsroom():void{
  [$org,$site]=$this->provision(['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123']);
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  Auth::forgetGuards();Auth::shouldUse('web');
  $base='https://'.$site->domain;
  $this->post($base.'/login',['email'=>$owner->email,'password'=>'temporary-password-123'])->assertRedirect($base.'/newsroom/change-password');
  $this->assertNotNull($owner->fresh()->last_login_at);
  $this->get($base.'/newsroom')->assertRedirect($base.'/newsroom/change-password');
  $this->get($base.'/newsroom/billing')->assertRedirect($base.'/newsroom/change-password');
  $this->post($base.'/newsroom/change-password',['current_password'=>'temporary-password-123','password'=>'private-password-456','password_confirmation'=>'private-password-456'])->assertRedirect($base.'/newsroom')->assertSessionHasNoErrors();
  $this->assertFalse($owner->fresh()->must_change_password);
  Auth::forgetGuards();
  $this->actingAs($owner->fresh(),'web')->withSession(['publisher_session_version'=>1])->get($base.'/newsroom')->assertOk();
  $this->get($base.'/login')->assertRedirect($base.'/newsroom');
  $owner->fresh()->forceFill(['session_version'=>2])->save();
  $this->actingAs($owner->fresh(),'web')->withSession(['publisher_session_version'=>1])->get($base.'/newsroom')->assertRedirect($base.'/login');
 }
 public function test_email_setup_is_pending_without_real_mail_transport():void{
  [$org,$site]=$this->provision(['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'email']);
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  $this->assertTrue($owner->password_setup_pending);
  $this->assertFalse($owner->must_change_password);
  $this->assertTrue(PlatformAudit::where('action','owner.setup_email_unavailable')->exists());
 }

 public function test_operator_can_edit_publisher_information_without_overwriting_bilingual_profile():void{
  [$org,$site,$url]=$this->provision();
  $site->update(['publisher_profile'=>['about_en'=>'Keep this information','about_ne'=>'Keep translation']]);
  $this->post($url.'/profile',['name'=>'Updated website','tagline'=>'New tagline','legal_name'=>'Publisher Ltd','registration_number'=>'12345','contact_email'=>'public@example.test','contact_phone'=>'0123456789','contact_address'=>'Public business address'])->assertRedirect()->assertSessionHasNoErrors();
  $site->refresh();
  $this->assertSame('Updated website',$site->name);
  $this->assertSame('Publisher Ltd',$site->publisher_profile['legal_name']);
  $this->assertSame('Keep this information',$site->publisher_profile['about_en']);
  $this->assertSame('Keep translation',$site->publisher_profile['about_ne']);
  $this->assertTrue(PlatformAudit::where('action','website.profile_updated')->where('subject_id',$site->id)->exists());
 }
 public function test_operator_can_change_inactive_domain_and_reset_verification():void{
  [$org,$site,$url]=$this->provision();$old=$site->domain_token;
  $data=['domain'=>'new-publisher.example.test','confirm_domain_change'=>1];
  $this->post($url.'/domain',$data)->assertSessionHasErrors('domain');
  $this->post($url.'/status',['active'=>0])->assertRedirect();
  $this->post($url.'/domain',['domain'=>'admin.example.test','confirm_domain_change'=>1])->assertSessionHasErrors('domain');
  $this->post($url.'/domain',$data)->assertRedirect()->assertSessionHasNoErrors();
  $site->refresh();$this->assertSame('new-publisher.example.test',$site->domain);$this->assertFalse($site->active);
  $this->assertNull($site->domain_verified_at);$this->assertNotSame($old,$site->domain_token);
  $this->post($url.'/status',['active'=>1,'verified'=>1])->assertSessionHasErrors('active');
 }
 public function test_operator_can_change_owner_email_with_previous_access_revoked():void{
  [$org,$site,$url]=$this->provision(['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123']);
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  $oldToken=\Illuminate\Support\Facades\Password::broker('users')->createToken($owner);
  $this->post($url.'/owners/'.$owner->id.'/profile',['owner_name'=>'Updated Owner','owner_email'=>'operator@example.test'])->assertSessionHasErrors('owner_email');
  $this->post($url.'/owners/'.$owner->id.'/profile',['owner_name'=>'Updated Owner','owner_email'=>'new-owner@example.test'])->assertRedirect()->assertSessionHasNoErrors();
  $updated=$owner->fresh();$this->assertSame('new-owner@example.test',$updated->email);
  $this->assertSame('Updated Owner',$updated->name);$this->assertTrue($updated->password_setup_pending);
  $this->assertFalse(Hash::check('temporary-password-123',$updated->password));
  $this->assertSame(1,$updated->session_version);
  $this->assertFalse(\Illuminate\Support\Facades\Password::broker('users')->tokenExists($owner,$oldToken));
 }
 public function test_owner_profile_validation_returns_to_publisher_instead_of_logo():void{
  [$org,$site,$url]=$this->provision(['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123']);
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  $publisher=route('platform.organisation',$org);
  $logo=$url.'/branding/logo?v=1';
  $this->withSession(['_previous'=>['url'=>$logo]])
   ->post($url.'/owners/'.$owner->id.'/profile',['owner_name'=>'Edited Owner','owner_email'=>'operator@example.test'])
   ->assertRedirect($publisher)->assertSessionHasErrors('owner_email')
   ->assertSessionHas('owner_profile_edit',$site->id.':'.$owner->id)
   ->assertSessionHasInput('owner_name','Edited Owner');
  $this->assertSame('owner@example.test',$owner->fresh()->email);
  $page=$this->get($publisher)->assertOk()->assertSee('value="Edited Owner"',false);
  $this->assertMatchesRegularExpression('/<details id="owner-profile-'.$site->id.'-'.$owner->id.'"\s+open\b/',$page->getContent());
 }

 public function test_established_customer_email_rejection_stays_on_owner_form():void{
  [$org,$site,$url]=$this->provision(['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123']);
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  $customer=app(\App\Commercial\PublisherCustomerAccounts::class)->linked($site);
  $this->assertNotNull($customer);
  $customer->forceFill(['email_verified_at'=>now()])->save();
  $publisher=route('platform.organisation',$org);
  $this->withSession(['_previous'=>['url'=>$url.'/branding/logo?v=1']])
   ->post($url.'/owners/'.$owner->id.'/profile',['owner_name'=>'Edited Owner','owner_email'=>'new-owner@example.test'])
   ->assertRedirect($publisher)->assertSessionHasErrors(['owner_email'=>'This is an established commercial account. Use Verified owner email change for the same owner; changing to a different owner requires verified ownership transfer.'])
   ->assertSessionHas('owner_profile_edit',$site->id.':'.$owner->id);
  $this->assertSame('owner@example.test',$owner->fresh()->email);
  $this->assertSame('owner@example.test',$customer->fresh()->email);
  $this->assertSame(0,$owner->fresh()->session_version);
 }

 public function test_verified_email_change_preserves_owner_customer_and_billing_identities():void{
  [$org,$site,$url,$operator]=$this->provision(['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123']);
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  $customer=app(\App\Commercial\PublisherCustomerAccounts::class)->linked($site);
  $this->assertNotNull($customer);
  $customer->forceFill(['email_verified_at'=>now(),'password'=>'customer-password-123','totp_secret'=>'JBSWY3DPEHPK3PXP'])->save();
  $customerPassword=$customer->password;
  $ownerPassword=$owner->password;
  $oldReset=\Illuminate\Support\Facades\Password::broker('users')->createToken($owner);
  $session=app(\App\Commercial\CustomerSession::class)->start($customer);
  $db=\Illuminate\Support\Facades\DB::class;
  $db::table('customer_security_tokens')->updateOrInsert(['customer_account_id'=>$customer->id,'purpose'=>'reset'],['digest'=>hash('sha256','old reset code'),'expires_at'=>now()->addHour()]);
  $contract=$db::table('hosting_contracts')->where('publisher_site_id',$site->id)->value('id');
  if(!$contract)$contract=$db::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$site->id,'monthly_price_pence'=>1500,'billing_interval'=>'monthly','next_bill_on'=>now('UTC')->addMonth()->toDateString(),'created_at'=>now(),'updated_at'=>now()]);
  $mandate=$db::table('hosting_autopay_mandates')->insertGetId(['customer_account_id'=>$customer->id,'kind'=>'shared','service_id'=>$contract,'reference'=>(string)\Illuminate\Support\Str::uuid(),'test_mode'=>true,'amount_pence'=>1500,'interval'=>'monthly','first_period'=>now('UTC')->toDateString(),'state'=>'active','consented_at'=>now(),'stripe_customer'=>'cus_email_change','stripe_method'=>'pm_email_change','created_at'=>now(),'updated_at'=>now()]);

  $code=null;$recipients=[];
  \Illuminate\Support\Facades\Mail::shouldReceive('raw')->twice()->andReturnUsing(function($body,$callback)use(&$code,&$recipients){
   $message=new \Illuminate\Mail\Message(new \Symfony\Component\Mime\Email());
   $callback($message);
   $recipients[]=$message->getSymfonyMessage()->getTo()[0]->getAddress();
   if(preg_match('/Verification code: ([a-f0-9]{64})/',$body,$matches))$code=$matches[1];
   return null;
  });
  $endpoint=$url.'/owners/'.$owner->id.'/email-change';
  $publisher=route('platform.organisation',$org);
  $data=['new_owner_email'=>'new-owner@example.test','password'=>'operator-password-123','reason'=>'Owner confirmed the new mailbox','confirmed'=>'1'];
  $this->post($endpoint,array_replace($data,['action'=>'request','password'=>'wrong-password']))->assertRedirect($publisher)->assertSessionHasErrors('password');
  $this->assertDatabaseMissing('customer_security_tokens',['customer_account_id'=>$customer->id,'purpose'=>'email_change']);

  $this->post($endpoint,$data+['action'=>'request'])->assertRedirect($publisher)->assertSessionHasNoErrors();
  $this->assertIsString($code);
  $this->assertSame(['new-owner@example.test'],$recipients);
  $this->assertSame('owner@example.test',$customer->fresh()->email);
  $this->assertSame('owner@example.test',$owner->fresh()->email);
  $this->assertSame(0,$customer->fresh()->session_version);
  $this->assertNotSame($code,$db::table('customer_security_tokens')->where('customer_account_id',$customer->id)->where('purpose','email_change')->value('digest'));

  $this->post($endpoint,array_replace($data,['action'=>'confirm','new_owner_email'=>'wrong-target@example.test','email_change_code'=>$code]))->assertRedirect($publisher)->assertSessionHasErrors('email_change_code');
  $this->assertNull(session()->getOldInput('email_change_code'));
  $this->assertNull(session()->getOldInput('password'));
  $this->post($endpoint,$data+['action'=>'confirm','email_change_code'=>str_repeat('0',64)])->assertRedirect($publisher)->assertSessionHasErrors('email_change_code');
  $this->assertSame('owner@example.test',$owner->fresh()->email);

  $this->post($endpoint,$data+['action'=>'confirm','email_change_code'=>$code])->assertRedirect($publisher)->assertSessionHasNoErrors();
  $this->assertSame(['new-owner@example.test','owner@example.test'],$recipients);
  $this->assertSame('new-owner@example.test',$customer->fresh()->email);
  $this->assertSame('new-owner@example.test',$owner->fresh()->email);
  $this->assertSame($customerPassword,$customer->fresh()->password);
  $this->assertSame($ownerPassword,$owner->fresh()->password);
  $this->assertSame('JBSWY3DPEHPK3PXP',$customer->fresh()->totp_secret);
  $this->assertTrue(\App\Commercial\CustomerSecurity::verified($customer->fresh()));
  $this->assertSame(1,$customer->fresh()->session_version);
  $this->assertSame(1,$owner->fresh()->session_version);
  $this->assertSame(0,app(\App\Commercial\CustomerSession::class)->remaining($session,$customer->id,$customer->fresh()->session_version));
  $this->assertFalse(\Illuminate\Support\Facades\Password::broker('users')->tokenExists($owner,$oldReset));
  $this->assertDatabaseMissing('customer_security_tokens',['customer_account_id'=>$customer->id]);
  $this->assertDatabaseHas('customer_organisations',['customer_account_id'=>$customer->id,'organisation_id'=>$org->id]);
  $this->assertDatabaseHas('website_members',['website_id'=>$site->id,'user_id'=>$owner->id,'role'=>'owner']);
  $this->assertDatabaseHas('hosting_autopay_mandates',['id'=>$mandate,'customer_account_id'=>$customer->id,'state'=>'active']);
  $this->assertSame($site->domain,$site->fresh()->domain);
  $this->assertTrue(PlatformAudit::where('action','owner.email_change_verified')->where('subject_id',$owner->id)->exists());
  $this->assertStringNotContainsString($code,PlatformAudit::all()->toJson());
  // A code cannot be used to change to yet another email.
  $this->post($endpoint,array_replace($data,['action'=>'confirm','new_owner_email'=>'another@example.test','email_change_code'=>$code]))->assertRedirect($publisher)->assertSessionHasErrors('email_change_code');
  $this->assertSame('new-owner@example.test',$customer->fresh()->email);
 }

 public function test_verified_email_change_rejects_expired_or_stale_requests_without_mutating_accounts():void{
  [$org,$site,$url]=$this->provision(['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123']);
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  $customer=app(\App\Commercial\PublisherCustomerAccounts::class)->linked($site);
  $this->assertNotNull($customer);
  $customer->forceFill(['email_verified_at'=>now()])->save();
  $code=null;
  \Illuminate\Support\Facades\Mail::shouldReceive('raw')->twice()->andReturnUsing(function($body,$callback)use(&$code){
   if(preg_match('/Verification code: ([a-f0-9]{64})/',$body,$matches))$code=$matches[1];
   return null;
  });
  $endpoint=$url.'/owners/'.$owner->id.'/email-change';
  $publisher=route('platform.organisation',$org);
  $data=['new_owner_email'=>'new-owner@example.test','password'=>'operator-password-123','reason'=>'Same owner requests email correction','confirmed'=>'1'];
  $this->post($endpoint,$data+['action'=>'request'])->assertRedirect($publisher)->assertSessionHasNoErrors();
  $this->assertIsString($code);
  $customer->forceFill(['session_version'=>1])->save();
  $this->post($endpoint,$data+['action'=>'confirm','email_change_code'=>$code])->assertRedirect($publisher)->assertSessionHasErrors('email_change_code');
  $this->travel(2)->minutes();
  $this->post($endpoint,$data+['action'=>'request'])->assertRedirect($publisher)->assertSessionHasNoErrors();
  $this->assertIsString($code);
  $this->travel(16)->minutes();
  $this->post($endpoint,$data+['action'=>'confirm','email_change_code'=>$code])->assertRedirect($publisher)->assertSessionHasErrors('email_change_code');
  $this->assertSame('owner@example.test',$customer->fresh()->email);
  $this->assertSame('owner@example.test',$owner->fresh()->email);
  $this->assertSame(0,$owner->fresh()->session_version);
 }

 public function test_verified_email_change_rejects_duplicate_addresses_and_shared_customer_identity():void{
  [$org,$site,$url]=$this->provision(['owner_name'=>'Owner','owner_email'=>'owner@example.test','password_setup'=>'manual','password'=>'temporary-password-123','password_confirmation'=>'temporary-password-123']);
  $owner=$site->members()->wherePivot('role','owner')->firstOrFail();
  $customer=app(\App\Commercial\PublisherCustomerAccounts::class)->linked($site);
  $this->assertNotNull($customer);
  $customer->forceFill(['email_verified_at'=>now()])->save();
  \App\Models\CustomerAccount::create(['name'=>'Other','email'=>'taken@example.test','password'=>'other-customer-password']);
  \Illuminate\Support\Facades\Mail::shouldReceive('raw')->never();
  $endpoint=$url.'/owners/'.$owner->id.'/email-change';
  $publisher=route('platform.organisation',$org);
  $data=['password'=>'operator-password-123','reason'=>'Same owner requests email correction','confirmed'=>'1','action'=>'request'];
  $this->post($endpoint,$data+['new_owner_email'=>'taken@example.test'])->assertRedirect($publisher)->assertSessionHasErrors('new_owner_email');
  $other=Organisation::create(['name'=>'Other publisher','slug'=>'other-publisher']);
  \Illuminate\Support\Facades\DB::table('customer_organisations')->insert(['organisation_id'=>$other->id,'customer_account_id'=>$customer->id]);
  $this->post($endpoint,$data+['new_owner_email'=>'new-owner@example.test'])->assertRedirect($publisher)->assertSessionHasErrors('new_owner_email');
  $this->assertDatabaseMissing('customer_security_tokens',['customer_account_id'=>$customer->id,'purpose'=>'email_change']);
  $this->assertSame('owner@example.test',$customer->fresh()->email);
  $this->assertSame('owner@example.test',$owner->fresh()->email);
 }

}
