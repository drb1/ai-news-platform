<?php
namespace Tests\Feature;
use App\Hosting\HostingAutopay;
use App\Models\{CustomerAccount,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
final class HostingAutopayTest extends TestCase{
 use RefreshDatabase;
 public function test_hosted_setup_verifies_consent_and_rejects_cross_customer_access():void{
  $this->seed();$this->freezeTime();$site=Website::firstOrFail();$site->update(['active'=>true]);
  $customer=CustomerAccount::create(['name'=>'Client','email'=>'setup-autopay@example.test','password'=>'example-password-1']);
  $other=CustomerAccount::create(['name'=>'Other','email'=>'other-autopay@example.test','password'=>'example-password-2']);
  DB::table('customer_organisations')->insert(['customer_account_id'=>$customer->id,'organisation_id'=>$site->organisation_id]);
  $date=now('UTC')->addMonth()->toDateString();$c=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$site->id,'monthly_price_pence'=>1500,'billing_interval'=>'monthly','next_bill_on'=>$date,'created_at'=>now(),'updated_at'=>now()]);
  config(['hosting.stripe_secret'=>'sk_test_example','hosting.stripe_webhook_secret'=>'whsec_example','hosting.stripe_test_enabled'=>true,'hosting.stripe_live_enabled'=>false,'hosting.autopay_test_enabled'=>true]);
  Http::fake([
   'https://api.stripe.com/v1/customers'=>Http::response(['id'=>'cus_setup','livemode'=>false]),
   'https://api.stripe.com/v1/checkout/sessions'=>Http::response(['id'=>'cs_test_setup','url'=>'https://checkout.stripe.com/setup']),
   'https://api.stripe.com/v1/checkout/sessions/cs_test_setup'=>fn()=>Http::response(['id'=>'cs_test_setup','status'=>'complete','mode'=>'setup','livemode'=>false,'customer'=>'cus_setup','client_reference_id'=>DB::table('hosting_autopay_mandates')->value('reference'),'metadata'=>['hosting_mandate'=>DB::table('hosting_autopay_mandates')->value('reference')],'setup_intent'=>'seti_setup']),
   'https://api.stripe.com/v1/setup_intents/seti_setup'=>fn()=>Http::response(['id'=>'seti_setup','status'=>'succeeded','usage'=>'off_session','livemode'=>false,'customer'=>'cus_setup','metadata'=>['hosting_mandate'=>DB::table('hosting_autopay_mandates')->value('reference')],'payment_method'=>'pm_setup']),
  ]);
  $svc=app(HostingAutopay::class);$url='https://localhost/platform-admin/customer/autopay';
  try{$svc->setup($other->id,'shared',$c,1500,'monthly',$date,$url);$this->fail('Foreign service accepted');}catch(\RuntimeException){}
  try{$svc->setup($customer->id,'shared',$c,1499,'monthly',$date,$url);$this->fail('Incorrect amount accepted');}catch(\RuntimeException){}
  try{$svc->setup($customer->id,'shared',$c,1500,'monthly',now('UTC')->addMonths(2)->toDateString(),$url);$this->fail('Incorrect period accepted');}catch(\RuntimeException){}
  Http::assertNothingSent();
  $this->assertSame('https://checkout.stripe.com/setup',$svc->setup($customer->id,'shared',$c,1500,'monthly',$date,$url));
  $m=DB::table('hosting_autopay_mandates')->value('id');
  try{$svc->finish($other->id,$m);$this->fail('Foreign setup accepted');}catch(\RuntimeException){}
  $svc->finish($customer->id,$m);
  $this->assertDatabaseHas('hosting_autopay_mandates',['id'=>$m,'state'=>'active','stripe_method'=>'pm_setup','amount_pence'=>1500,'first_period'=>$date]);
 }
 public function test_only_authorised_matching_test_statement_is_attempted_once():void{
  $this->seed();$this->freezeTime();$site=Website::firstOrFail();$site->update(['active'=>true]);
  $customer=CustomerAccount::create(['name'=>'Client','email'=>'autopay@example.test','password'=>'example-password-1']);
  DB::table('customer_organisations')->insert(['customer_account_id'=>$customer->id,'organisation_id'=>$site->organisation_id]);
  $c=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$site->id,'monthly_price_pence'=>1500,'billing_interval'=>'monthly','next_bill_on'=>now('UTC')->addMonth()->toDateString(),'created_at'=>now(),'updated_at'=>now()]);
  $i=DB::table('hosting_invoices')->insertGetId(['hosting_contract_id'=>$c,'period_start'=>now('UTC')->toDateString(),'period_end'=>now('UTC')->addMonth()->toDateString(),'amount_pence'=>1500,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
  $m=DB::table('hosting_autopay_mandates')->insertGetId(['customer_account_id'=>$customer->id,'kind'=>'shared','service_id'=>$c,'reference'=>(string)\Illuminate\Support\Str::uuid(),'test_mode'=>true,'amount_pence'=>1500,'interval'=>'monthly','first_period'=>now('UTC')->toDateString(),'state'=>'active','consented_at'=>now(),'stripe_customer'=>'cus_test','stripe_method'=>'pm_test','created_at'=>now(),'updated_at'=>now()]);
  config(['hosting.stripe_secret'=>'sk_test_example','hosting.stripe_webhook_secret'=>'whsec_example','hosting.stripe_test_enabled'=>true,'hosting.stripe_live_enabled'=>false,'hosting.autopay_test_enabled'=>false]);
  $service=app(HostingAutopay::class);$this->assertSame(0,$service->collect());
  config(['hosting.autopay_test_enabled'=>true]);
  Http::fake(['https://api.stripe.com/v1/payment_intents'=>fn($r)=>Http::response(['id'=>'pi_autopay','livemode'=>false,'metadata'=>$r['metadata'],'customer'=>'cus_test','payment_method'=>'pm_test','amount'=>1500,'amount_received'=>1500,'currency'=>'gbp','status'=>'succeeded'])]);
  $this->assertSame(1,$service->collect());$this->assertSame(0,$service->collect());
  $this->assertDatabaseHas('hosting_payment_attempts',['invoice_id'=>$i,'method'=>'autopay','state'=>'test_paid']);$this->assertDatabaseHas('hosting_invoices',['id'=>$i,'state'=>'open']);
  $service->revoke($customer->id,$m);$this->assertDatabaseHas('hosting_autopay_mandates',['id'=>$m,'state'=>'revoked']);
 }
}
