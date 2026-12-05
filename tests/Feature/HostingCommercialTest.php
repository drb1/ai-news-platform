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
}
