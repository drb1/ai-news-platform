<?php
namespace Tests\Feature;

use App\Models\{Article,Category,Licence,Organisation,Plan,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndependentPlatformTest extends TestCase {
 use RefreshDatabase;
 private function hosts(bool $sharedBase=false):void{
  config(['lnn.public_host'=>'platform.example.test','lnn.platform_host'=>$sharedBase?'admin.platform.example.test':'admin.example.test','lnn.publisher_base_domain'=>$sharedBase?'platform.example.test':'sites.example.test','lnn.platform_name'=>'Independent News Platform']);
 }
 public function test_platform_initialization_creates_no_founder_and_reserves_hosts():void{
  $this->hosts();
  $this->artisan('platform:initialize')->assertSuccessful();
  $this->artisan('platform:initialize')->assertSuccessful();
  $this->seed();
  $this->assertSame(2,Plan::where('active',true)->count());$this->assertDatabaseHas('plans',['code'=>'software-core','active'=>false]);$this->assertDatabaseHas('plans',['code'=>'software-managed-ai','active'=>false]);$this->assertDatabaseCount('plans',4);$this->assertDatabaseCount('organisations',0);$this->assertDatabaseCount('websites',0);$this->assertDatabaseCount('licences',0);
  $this->get('https://platform.example.test/')->assertOk()->assertSee('Independent News Platform')->assertSee('One newsroom.')->assertSee('Two languages.');
  $this->get('https://platform.example.test/newsroom')->assertNotFound();
  $this->get('https://platform.example.test/platform-admin/login')->assertNotFound();
  $this->get('https://admin.example.test/')->assertRedirect('https://admin.example.test/platform-admin');
  $this->get('https://unknown.sites.example.test/')->assertNotFound();
 }
 public function test_two_publishers_with_managed_and_custom_domains_are_isolated():void{
  $this->assertPublisherIsolation(false);
 }
 public function test_shared_public_base_supports_managed_and_custom_publishers():void{
  $this->assertPublisherIsolation(true);
 }
 private function assertPublisherIsolation(bool $sharedBase):void{
  $this->hosts($sharedBase);$this->artisan('platform:initialize')->assertSuccessful();
  $base=config('lnn.publisher_base_domain');$admin=config('lnn.platform_host');
  $plan=Plan::where('code','essential')->where('active',true)->firstOrFail();$operator=User::create(['name'=>'Operator','email'=>'platform-operator@example.test','password'=>'long-test-password','role'=>'platform_admin']);
  $this->actingAs($operator,'platform');
  $root='https://'.$admin.'/platform-admin';
  $data=['name'=>'Alpha News','slug'=>'alpha','plan_id'=>$plan->id,'kind'=>'lifetime','owner_name'=>'Alpha Owner','owner_email'=>'alpha-owner@example.test'];
  $this->post($root.'/organisations',$data)->assertRedirect()->assertSessionHasNoErrors();
  $alpha=Organisation::where('slug','alpha')->firstOrFail();$a=$alpha->websites()->firstOrFail();$ownerA=$a->members()->firstOrFail();
  $this->assertSame('alpha.'.$base,$a->domain);$this->assertNotNull($a->domain_verified_at);$this->assertFalse($a->active);
  $this->assertSame('owner',$ownerA->pivot->role);$this->assertSame('disabled',$alpha->licence->ai_mode);
  $this->get('https://'.$a->domain.'/')->assertNotFound();
  $this->post($root.'/organisations/'.$alpha->id.'/sites/'.$a->id.'/status',['active'=>1,'verified'=>1])->assertRedirect();
  $this->post($root.'/organisations',array_replace($data,['name'=>'Beta News','slug'=>'beta','domain'=>'beta-news.example.test','owner_name'=>'Beta Owner','owner_email'=>'beta-owner@example.test']))->assertRedirect();
  $beta=Organisation::where('slug','beta')->firstOrFail();$b=$beta->websites()->firstOrFail();$ownerB=$b->members()->firstOrFail();
  $this->assertNull($b->domain_verified_at);
  $this->post($root.'/organisations/'.$beta->id.'/sites/'.$b->id.'/status',['active'=>1,'verified'=>1])->assertSessionHasErrors('active');
  $b->update(['domain_verified_at'=>now()]);
  $this->post($root.'/organisations/'.$beta->id.'/sites/'.$b->id.'/status',['active'=>1,'verified'=>1])->assertRedirect();
  foreach([['reserved','admin.'.$base],['api','api.'.$base],['nested','nested.alpha.'.$base],['duplicate',$a->domain],['platform','platform.example.test'],['admin-host',$admin]] as [$slug,$domain]){
   $this->post($root.'/organisations',array_replace($data,['slug'=>$slug,'domain'=>$domain,'owner_email'=>$slug.'@example.test']))->assertSessionHasErrors('domain');
  }
  foreach([[$a,$ownerA,'Alpha exclusive'],[$b,$ownerB,'Beta exclusive']] as [$site,$owner,$title]){
   app(CurrentSite::class)->run($site,fn()=>Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'slug'=>'same-slug','title'=>$title,'body'=>'Test story','status'=>'published','published_at'=>now()->subMinute()]));
  }
  $this->get('https://'.$a->domain.'/news/same-slug')->assertOk()->assertSee('Alpha exclusive')->assertDontSee('Beta exclusive');
  $this->get('https://'.$b->domain.'/news/same-slug')->assertOk()->assertSee('Beta exclusive')->assertDontSee('Alpha exclusive');
  $this->get('https://unknown.'.$base.'/')->assertNotFound();
  $this->get('https://platform.example.test/platform-admin/login')->assertNotFound();
  $this->get('https://'.$a->domain.'/platform-admin/login')->assertNotFound();
  $this->get('https://platform.example.test/')->assertOk()->assertDontSee('Alpha exclusive');
  $ownerA->forceFill(['password_setup_pending'=>false])->save(); // Simulate completed email setup for isolation assertions.
  $this->actingAs($ownerA,'web')->get('https://'.$b->domain.'/newsroom')->assertForbidden();
  $this->get('https://'.$a->domain.'/newsroom')->assertOk();
 }
}
