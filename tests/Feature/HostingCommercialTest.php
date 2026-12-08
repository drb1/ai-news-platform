<?php
namespace Tests\Feature;
use App\Hosting\{HostingBilling,HostingUsage,ProvisionVps};
use App\Models\{Website,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
final class HostingCommercialTest extends TestCase{
 use RefreshDatabase;
 public function test_recurring_statements_are_tenant_scoped_and_idempotent():void{
  $this->seed();$s=Website::firstOrFail();$s->update(['active'=>true]);
  $id=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$s->id,'monthly_price_pence'=>1500,'billing_interval'=>'annual','next_bill_on'=>now('UTC')->toDateString(),'created_at'=>now(),'updated_at'=>now()]);
  $service=app(HostingBilling::class);
  $this->assertSame(1,$service->issueDue());$this->assertSame(0,$service->issueDue());
  $this->assertDatabaseHas('hosting_invoices',['hosting_contract_id'=>$id,'amount_pence'=>18000,'state'=>'open']);
  $this->assertCount(1,$service->statement($s->id)['invoices']);$this->assertCount(0,$service->statement($s->id+1000)['invoices']);
  $this->assertNull(app(HostingUsage::class)->read($s)['warning']);
  $admin=User::create(['name'=>'Operator','email'=>'commercial@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $this->actingAs($admin,'platform')->get('http://localhost/platform-admin/hosting/commercial')->assertOk()->assertSee('Hosting statements');
 }
 public function test_provider_preview_and_disabled_paid_action():void{
  config(['hosting.hetzner_token'=>'test-key','hosting.allow_provision'=>false]);
  Http::fake(['https://api.hetzner.cloud/v1/server_types*'=>Http::response(['server_types'=>[['name'=>'test-type','cores'=>2,'memory'=>4,'disk'=>40,'prices'=>[]]]])]);
  $p=DB::table('hosting_pools')->insertGetId(['name'=>'Cloud','provider'=>'hetzner','cpu'=>2,'ram_mib'=>4096,'disk_gib'=>40,'ipv4'=>1,'monthly_cost_pence'=>500,'created_at'=>now(),'updated_at'=>now()]);
  $id=DB::table('hosting_allocations')->insertGetId(['hosting_pool_id'=>$p,'label'=>'Client','kind'=>'resale','state'=>'reserved','cpu'=>2,'ram_mib'=>4096,'disk_gib'=>40,'ipv4'=>1,'monthly_price_pence'=>1000,'created_at'=>now(),'updated_at'=>now()]);
  $service=app(ProvisionVps::class);
  $this->assertSame('preview',$service->run($id,'test-type','fsn1',1,false)['state']);
  try{$service->run($id,'test-type','fsn1',1,true);$this->fail('Expected disabled provisioning');}catch(\RuntimeException $e){$this->assertStringContainsString('disabled',$e->getMessage());}
  Http::assertNotSent(fn($r)=>$r->method()==='POST');$this->assertDatabaseCount('hosting_provision_requests',0);
 }

 public function test_uncontracted_central_publisher_is_visible_and_can_be_assigned_directly():void{
  $this->seed();$s=Website::firstOrFail();$s->update(['remote_server_id'=>null]);
  DB::table('hosting_contracts')->where('publisher_site_id',$s->id)->delete();
  $admin=User::create(['name'=>'Operator','email'=>'assign-hosting@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $url='http://localhost/platform-admin/hosting/commercial';
  $this->actingAs($admin,'platform')->get($url)->assertOk()->assertSee($s->domain)->assertSee('No hosting contract')->assertSee('Assign hosting terms');
  $package=DB::table('hosting_packages')->insertGetId(['name'=>'Business hosting regression','price_pence'=>1999,'storage_warning_gib'=>24,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $this->from($url)->post('http://localhost/platform-admin/hosting/schedule/'.$s->id,['package_id'=>$package,'billing_interval'=>'monthly'])->assertRedirect($url);
  $this->assertDatabaseHas('hosting_contracts',['publisher_site_id'=>$s->id,'hosting_package_id'=>$package,'monthly_price_pence'=>1999,'storage_warning_gib'=>24,'next_bill_on'=>null]);
  $this->assertDatabaseCount('hosting_invoices',0);
  $this->get($url)->assertOk()->assertSee($s->domain)->assertSee('£19.99/month')->assertSee('not scheduled');
 }

 public function test_focused_publisher_billing_and_pound_prices():void{
  $this->seed();$s=Website::firstOrFail();$s->update(['remote_server_id'=>null]);
  $other=Website::create(['organisation_id'=>$s->organisation_id,'name'=>'Unrelated billing website','domain'=>'unrelated-billing.example.test','active'=>false]);
  $admin=User::create(['name'=>'Operator','email'=>'workspace-billing@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $url='http://localhost/platform-admin/hosting/commercial?website='.$s->id;
  $this->actingAs($admin,'platform')->get($url)->assertOk()->assertSee($s->domain)->assertDontSee($other->domain)->assertSee('Monthly price (£)');
  $this->from($url)->post('http://localhost/platform-admin/hosting/packages',['name'=>'Friendly price','price_gbp'=>'19.99'])->assertRedirect($url);
  $this->assertDatabaseHas('hosting_packages',['name'=>'Friendly price','price_pence'=>1999]);
  $this->from($url)->post('http://localhost/platform-admin/hosting/schedule/'.$s->id,['price_gbp'=>'12.05','billing_interval'=>'monthly'])->assertRedirect($url);
  $this->assertDatabaseHas('hosting_contracts',['publisher_site_id'=>$s->id,'monthly_price_pence'=>1205,'next_bill_on'=>null]);
  $this->from($url)->post('http://localhost/platform-admin/hosting/schedule/'.$s->id,['price_gbp'=>'12.005','billing_interval'=>'monthly'])->assertSessionHasErrors('price_gbp');
  $this->assertDatabaseHas('hosting_contracts',['publisher_site_id'=>$s->id,'monthly_price_pence'=>1205]);
 }

 public function test_edit_hosting_package_preserves_agreed_contract_and_allows_retirement():void{
  $this->seed();$s=Website::firstOrFail();
  $admin=User::create(['name'=>'Operator','email'=>'package-edit@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $url='http://localhost/platform-admin/hosting/commercial';$base='http://localhost/platform-admin/hosting';
  $this->actingAs($admin,'platform')->from($url)->post($base.'/packages',['name'=>'Starter','price_gbp'=>'2.99','storage_warning_gib'=>4])->assertRedirect($url);
  $package=DB::table('hosting_packages')->where('name','Starter')->first();
  $this->from($url)->post($base.'/schedule/'.$s->id,['package_id'=>$package->id,'billing_interval'=>'monthly'])->assertRedirect($url);
  $this->get($url)->assertOk()->assertSee('Edit package')->assertSee('£35.88/year');
  $this->from($url)->post($base.'/packages/'.$package->id.'/edit',['name'=>'Starter revised','price_gbp'=>'3.49','storage_warning_gib'=>5,'active'=>0])->assertRedirect($url);
  $this->assertDatabaseHas('hosting_packages',['id'=>$package->id,'name'=>'Starter revised','price_pence'=>349,'storage_warning_gib'=>5,'active'=>false]);
  $this->assertDatabaseHas('hosting_contracts',['publisher_site_id'=>$s->id,'hosting_package_id'=>$package->id,'monthly_price_pence'=>299,'storage_warning_gib'=>4]);
  $this->from($url)->post($base.'/schedule/'.$s->id,['package_id'=>'keep','billing_interval'=>'annual'])->assertRedirect($url);
  $this->assertDatabaseHas('hosting_contracts',['publisher_site_id'=>$s->id,'hosting_package_id'=>$package->id,'monthly_price_pence'=>299,'storage_warning_gib'=>4,'billing_interval'=>'annual']);
  $this->from($url)->post($base.'/schedule/'.$s->id,['package_id'=>$package->id,'billing_interval'=>'monthly'])->assertSessionHasErrors('package_id');
  $this->assertDatabaseHas('platform_audits',['action'=>'hosting.package_updated','subject_id'=>$package->id]);
 }
}
