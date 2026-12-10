<?php
namespace Tests\Feature;

use App\Models\{Website,User,RemoteServer};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HostingManagementTest extends TestCase {
 use RefreshDatabase;
 private function operator():void{
  $this->seed();
  $admin=User::create(['name'=>'Hosting operator','email'=>'hosting-admin@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $this->actingAs($admin,'platform');
 }
 private function pool():int{
  $this->post('http://localhost/platform-admin/hosting/pools',['name'=>'Launch','provider'=>'Manual reseller','cpu'=>8,'ram_mib'=>16384,'disk_gib'=>200,'ipv4'=>2,'monthly_cost_pence'=>699])->assertRedirect();
  return (int)DB::table('hosting_pools')->value('id');
 }
 private function allocation(array $extra=[]):array{
  return $extra+['label'=>'Central','kind'=>'central','state'=>'reserved','cpu'=>6,'ram_mib'=>12288,'disk_gib'=>140,'ipv4'=>1,'monthly_price_pence'=>0];
 }
 public function test_capacity_and_integrated_publisher_billing():void{
  $url='http://localhost/platform-admin/hosting';
  $this->get($url)->assertRedirect();
  $this->operator();$pool=$this->pool();$path=$url.'/pools/'.$pool.'/allocations';
  $this->post($path,$this->allocation())->assertRedirect();
  $resale=$this->allocation(['label'=>'Client VPS','kind'=>'resale','cpu'=>2,'ram_mib'=>4096,'disk_gib'=>60,'monthly_price_pence'=>999]);
  $this->post($path,$resale)->assertRedirect();
  $this->post($path,$resale)->assertSessionHasErrors('cpu');
  $this->post($url.'/pools/'.$pool,['name'=>'Launch','provider'=>'Manual reseller','cpu'=>7,'ram_mib'=>16384,'disk_gib'=>200,'ipv4'=>2,'monthly_cost_pence'=>699])->assertSessionHasErrors('cpu');
  $site=Website::firstOrFail();$site->update(['publisher_profile'=>['contact_email'=>'contact@example.test']]);
  $this->post($url.'/publishers/'.$site->id,['monthly_price_pence'=>1499,'storage_warning_gib'=>30,'paid_through'=>'2027-01-01'])->assertRedirect();
  $this->assertSame('contact@example.test',$site->fresh()->publisher_profile['contact_email']);
  $this->assertSame(30,$site->fresh()->publisher_profile['storage_warning_gib']);
  $this->assertDatabaseHas('hosting_contracts',['publisher_site_id'=>$site->id,'monthly_price_pence'=>1499]);
  $this->get($url)->assertOk()->assertSee('Hosting management')->assertSee('Integrated managed hosting')->assertSee('14.99');
  $this->assertDatabaseCount('hosting_allocations',2);
  $id=DB::table('hosting_allocations')->where('kind','resale')->value('id');
  $this->post($path.'/'.$id.'/release',[])->assertSessionHasErrors('provider_reconciled');
  $this->post($path.'/'.$id.'/release',['provider_reconciled'=>1])->assertRedirect();
  $this->post($path,$resale)->assertRedirect();
  $this->assertDatabaseHas('hosting_allocations',['id'=>$id,'state'=>'released']);
 }
 public function test_remote_owned_site_cannot_get_integrated_charge_and_remote_admin_cannot_manage_pools():void{
  $this->operator();$url='http://localhost/platform-admin/hosting';
  $site=Website::firstOrFail();
  $server=RemoteServer::create(['name'=>'External','installation_id'=>(string)\Illuminate\Support\Str::uuid(),'token_hash'=>hash('sha256','test')]);
  $site->update(['remote_server_id'=>$server->id,'active'=>false]);
  $this->post($url.'/publishers/'.$site->id,['monthly_price_pence'=>100])->assertStatus(422);
  $this->assertDatabaseCount('hosting_contracts',0);
  $this->get($url)->assertOk()->assertSee('Client-owned / unassigned remote installation');
  config(['remote.mode'=>true]);$this->get($url)->assertNotFound();
 }

 public function test_dashboard_bounds_allocations_and_preserves_global_totals():void{
  $this->operator();$url='http://localhost/platform-admin/hosting';
  $stamp=now();$ids=[];
  for($i=1;$i<=12;$i++){
   $ids[]=DB::table('hosting_pools')->insertGetId(['name'=>sprintf('Pool %02d',$i),'provider'=>'Test','cpu'=>100,'ram_mib'=>100000,'disk_gib'=>1000,'ipv4'=>100,'monthly_cost_pence'=>100,'created_at'=>$stamp,'updated_at'=>$stamp]);
  }
  for($i=1;$i<=25;$i++)DB::table('hosting_allocations')->insert(['hosting_pool_id'=>$ids[0],'label'=>'Allocation '.$i,'kind'=>'resale','state'=>'confirmed','cpu'=>1,'ram_mib'=>512,'disk_gib'=>10,'ipv4'=>1,'monthly_price_pence'=>200,'created_at'=>$stamp,'updated_at'=>$stamp]);
  DB::table('hosting_allocations')->insert(['hosting_pool_id'=>$ids[0],'label'=>'Released','kind'=>'resale','state'=>'released','cpu'=>50,'ram_mib'=>512,'disk_gib'=>10,'ipv4'=>1,'monthly_price_pence'=>999,'created_at'=>$stamp,'updated_at'=>$stamp]);
  $capacity=app(\App\Hosting\HostingCapacity::class);
  DB::enableQueryLog();DB::flushQueryLog();
  try{$used=$capacity->usedForPools($ids);$this->assertCount(1,DB::getQueryLog());}finally{DB::disableQueryLog();DB::flushQueryLog();}
  $this->assertSame($capacity->used($ids[0]),$used[$ids[0]]);
  $this->assertSame(25,$used[$ids[0]]['cpu']);
  $this->assertSame(0,$used[$ids[1]]['cpu']);
  $response=$this->get($url)->assertOk();
  $this->assertCount(10,$response->viewData('pools'));
  $this->assertCount(20,$response->viewData('allocations'));
  $this->assertSame(1200,$response->viewData('poolCost'));
  $this->assertSame(5000,$response->viewData('resaleRevenue'));
  $second=$this->get($url.'?pools=2&allocations=2')->assertOk();
  $this->assertCount(2,$second->viewData('pools'));
  $this->assertCount(5,$second->viewData('allocations'));
  $this->assertSame(1200,$second->viewData('poolCost'));
  $this->assertCount(0,$this->get($url.'?pool='.$ids[1])->assertOk()->viewData('allocations'));
 }
}
