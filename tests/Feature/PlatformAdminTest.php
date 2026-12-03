<?php
namespace Tests\Feature;
use App\Models\{User,Organisation,Plan,Licence,Website,PlatformAudit,PlanPrice};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class PlatformAdminTest extends TestCase {
 use RefreshDatabase;
 private function admin():User{return User::create(['name'=>'Operator','email'=>'operator@example.test','password'=>'long-test-password','role'=>'platform_admin']);}
 private function url(string $path=''):string{return 'http://localhost/platform-admin'.$path;}
 public function test_host_and_role_are_required():void{
  $this->seed();$this->get($this->url())->assertRedirect($this->url('/login'));
  $editor=User::create(['name'=>'Editor','email'=>'editor@example.test','password'=>'long-test-password','role'=>'editor']);
  $this->actingAs($editor,'platform')->get($this->url())->assertForbidden();
  $this->actingAs($this->admin(),'platform')->get('http://127.0.0.1/platform-admin')->assertNotFound();
  $this->get($this->url())->assertOk();
 }
 public function test_permanent_licence_and_catalogue_prices():void{
  $this->actingAs($this->admin(),'platform');
  $this->post($this->url('/plans'),['name'=>'Standard','code'=>'standard','features'=>['cms','ai.summary'],'website_limit'=>1,'editor_limit'=>2])->assertRedirect();
  $plan=Plan::where('code','standard')->firstOrFail();
  $this->post($this->url('/plans/'.$plan->id.'/prices'),['currency'=>'GBP','period'=>'lifetime','amount_minor'=>14900])->assertRedirect();
  $this->assertDatabaseHas('plan_prices',['plan_id'=>$plan->id,'amount_minor'=>14900]);
  $this->post($this->url('/organisations'),['name'=>'Example News','slug'=>'example','domain'=>'news.example.test','plan_id'=>$plan->id,'kind'=>'lifetime'])->assertRedirect();
  $org=Organisation::where('slug','example')->firstOrFail();$site=$org->websites()->firstOrFail();$lic=$org->licence;
  $this->assertNull($lic->ends_at);$this->assertTrue($lic->isActive());$this->assertFalse($site->active);$this->assertSame('disabled',$lic->ai_mode);
  $this->post($this->url('/organisations/'.$org->id.'/sites'),['name'=>'Extra','domain'=>'extra.example.test'])->assertSessionHasErrors('domain');
  $this->post($this->url('/organisations/'.$org->id.'/sites/'.$site->id.'/status'),['active'=>1])->assertSessionHasErrors('verified');
  $this->post($this->url('/organisations/'.$org->id.'/sites/'.$site->id.'/status'),['active'=>1,'verified'=>1])->assertSessionHasErrors('active');
  $site->update(['domain_verified_at'=>now()]);
  $this->post($this->url('/organisations/'.$org->id.'/sites/'.$site->id.'/status'),['active'=>1,'verified'=>1])->assertRedirect();
  $this->assertTrue($site->fresh()->active);
  $this->post($this->url('/organisations/'.$org->id.'/licence'),['status'=>'active','reason'=>'test','ends_at'=>'2030-01-01'])->assertSessionHasErrors('ends_at');
  $this->assertNull($lic->fresh()->ends_at);
  $this->assertGreaterThanOrEqual(4,PlatformAudit::count());
 }
 public function test_other_organisation_website_cannot_be_updated():void{
  $this->seed();$this->actingAs($this->admin(),'platform');
  $org=Organisation::firstOrFail();$other=Organisation::create(['name'=>'Other','slug'=>'other']);
  $site=Website::create(['organisation_id'=>$other->id,'domain'=>'other.example.test','name'=>'Other','active'=>false]);
  $this->post($this->url('/organisations/'.$org->id.'/sites/'.$site->id.'/status'),['active'=>1,'verified'=>1])->assertNotFound();
  $this->assertFalse($site->fresh()->active);
 }
}
