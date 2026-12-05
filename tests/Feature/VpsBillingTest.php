<?php
namespace Tests\Feature;
use App\Hosting\VpsBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class VpsBillingTest extends TestCase{
 use RefreshDatabase;
 public function test_confirmed_resale_billing_is_idempotent():void{
  $p=DB::table('hosting_pools')->insertGetId(['name'=>'Test pool','provider'=>'manual','cpu'=>8,'ram_mib'=>8192,'disk_gib'=>80,'ipv4'=>2,'monthly_cost_pence'=>699,'created_at'=>now(),'updated_at'=>now()]);
  $a=DB::table('hosting_allocations')->insertGetId(['hosting_pool_id'=>$p,'label'=>'Client','kind'=>'resale','state'=>'confirmed','cpu'=>2,'ram_mib'=>2048,'disk_gib'=>20,'ipv4'=>1,'monthly_price_pence'=>1200,'provider_reference'=>'vps-test','billing_interval'=>'annual','next_bill_on'=>now('UTC')->toDateString(),'created_at'=>now(),'updated_at'=>now()]);
  $b=app(VpsBilling::class);$this->assertSame(1,$b->issueDue());$this->assertSame(0,$b->issueDue());
  $this->assertDatabaseHas('hosting_vps_invoices',['hosting_allocation_id'=>$a,'amount_pence'=>14400,'state'=>'open']);
  $this->assertDatabaseCount('hosting_vps_invoices',1);
 }
}
