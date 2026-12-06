<?php
namespace Tests\Feature;

use App\Commercial\{CommercialReport,CustomerAccess};
use App\Hosting\{HostingBilling,VpsBilling};
use App\Models\{CustomerAccount,Organisation,RemoteServer,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\TestCase;

final class MultiTenantBillingAcceptanceTest extends TestCase{
 use RefreshDatabase;

 public function test_bounded_mixed_tenant_billing_batches_and_customer_isolation():void{
  config(['remote.mode'=>false,'hosting.allow_provision'=>false,'hosting.stripe_live_enabled'=>false,'hosting.stripe_test_enabled'=>false,'hosting.autopay_live_enabled'=>false,'hosting.autopay_test_enabled'=>false,'commercial.notifications_enabled'=>false]);
  Http::preventStrayRequests();
  // Use a stable date, avoiding month-end and midnight boundary dependence.
  $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00','UTC'));
  $today=now('UTC')->toDateString();$future=now('UTC')->addMonth()->toDateString();
  $pool=DB::table('hosting_pools')->insertGetId(['name'=>'Synthetic scale pool','provider'=>'manual','cpu'=>64,'ram_mib'=>131072,'disk_gib'=>2000,'ipv4'=>32,'monthly_cost_pence'=>10000,'created_at'=>now(),'updated_at'=>now()]);
  $cases=[];$expectedShared=0;$expectedVps=0;
  for($i=0;$i<24;$i++){
   $customer=CustomerAccount::create(['name'=>'Scale customer '.$i,'email'=>'scale-'.$i.'@example.test','password'=>'fixture-password-123']);
   $org=Organisation::create(['name'=>'Scale publisher '.$i,'slug'=>'scale-'.$i]);
   $remote=$i===21?RemoteServer::create(['name'=>'External test','installation_id'=>(string)Str::uuid(),'token_hash'=>hash('sha256','synthetic-token')]):null;
   $site=Website::create(['organisation_id'=>$org->id,'remote_server_id'=>$remote?->id,'name'=>$org->name,'domain'=>'scale-'.$i.'.example.test','active'=>$i!==20]);
   DB::table('customer_organisations')->insert(['customer_account_id'=>$customer->id,'organisation_id'=>$org->id]);
   $interval=$i%2===0?'monthly':'annual';$factor=$interval==='annual'?12:1;
   $due=$i===22?$future:$today;$price=$i===23?0:1500+$i;
   $contract=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$site->id,'monthly_price_pence'=>$price,'billing_interval'=>$interval,'next_bill_on'=>$due,'created_at'=>now(),'updated_at'=>now()]);
   $state=match($i){20=>'reserved',21=>'released',default=>'confirmed'};
   $kind=$i===22?'central':'resale';$vpsPrice=$i>=22?0:999+$i;
   $vps=DB::table('hosting_allocations')->insertGetId(['hosting_pool_id'=>$pool,'label'=>'Scale allocation '.$i,'kind'=>$kind,'state'=>$state,'cpu'=>2,'ram_mib'=>4096,'disk_gib'=>50,'ipv4'=>1,'monthly_price_pence'=>$vpsPrice,'provider_reference'=>$state==='confirmed'?'synthetic-'.$i:null,'billing_interval'=>$interval,'next_bill_on'=>$due,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('customer_allocations')->insert(['customer_account_id'=>$customer->id,'hosting_allocation_id'=>$vps]);
   $cases[]=[$customer->id,$contract,$vps,$price*$factor,$vpsPrice*$factor,$interval];
   if($i<20){$expectedShared+=$price*$factor;$expectedVps+=$vpsPrice*$factor;}
  }
  $shared=app(HostingBilling::class);$vps=app(VpsBilling::class);
  foreach([7,7,6,0] as $expected){$this->assertSame($expected,$shared->issueDue(7));$this->assertSame($expected,$vps->issueDue(7));}
  $this->assertDatabaseCount('hosting_invoices',20);$this->assertDatabaseCount('hosting_vps_invoices',20);
  $this->assertDatabaseCount('commercial_notifications',40);
  $access=app(CustomerAccess::class);
  foreach($cases as $i=>[$customer,$contract,$allocation,$amount,$vpsAmount,$interval]){
   $sharedRows=$access->invoices($customer,'shared')->get();
   $vpsRows=$access->invoices($customer,'vps')->get();
   $this->assertCount($i<20?1:0,$sharedRows);
   $this->assertCount($i<20?1:0,$vpsRows);
   if($i<20){
    $this->assertSame($contract,(int)$sharedRows[0]->hosting_contract_id);
    $this->assertSame($allocation,(int)$vpsRows[0]->hosting_allocation_id);
    $this->assertSame($amount,(int)$sharedRows[0]->amount_pence);
    $this->assertSame($vpsAmount,(int)$vpsRows[0]->amount_pence);
    $end=$interval==='annual'?now('UTC')->addYear()->toDateString():$future;
    $this->assertSame($end,$sharedRows[0]->period_end);
    $this->assertSame($end,$vpsRows[0]->period_end);
   }
  }
  $report=app(CommercialReport::class)->read();
  $this->assertSame($expectedShared+$expectedVps,$report['outstanding']);
  $this->assertSame($expectedShared+$expectedVps,$report['billed']);
  $this->assertSame(0,$report['cash']);
  $this->assertDatabaseCount('hosting_payment_attempts',0);
  $this->assertDatabaseCount('hosting_provision_requests',0);
  config(['remote.mode'=>true]);$this->assertSame(0,$shared->issueDue());$this->assertSame(0,$vps->issueDue());
  Http::assertNothingSent();
 }
}
