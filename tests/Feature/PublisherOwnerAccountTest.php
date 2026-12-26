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
   ->assertRedirect($publisher)->assertSessionHasErrors(['owner_email'=>'This is an established commercial account. Changing its email requires verified ownership transfer, not a newsroom profile edit.'])
   ->assertSessionHas('owner_profile_edit',$site->id.':'.$owner->id);
  $this->assertSame('owner@example.test',$owner->fresh()->email);
  $this->assertSame('owner@example.test',$customer->fresh()->email);
  $this->assertSame(0,$owner->fresh()->session_version);
 }

}
