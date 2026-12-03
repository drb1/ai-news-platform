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
  $this->post($root.'/organisations',['name'=>'Publisher','slug'=>'publisher','plan_id'=>Plan::firstOrFail()->id,'kind'=>'complimentary']+$owner)->assertRedirect()->assertSessionHasNoErrors();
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
}
