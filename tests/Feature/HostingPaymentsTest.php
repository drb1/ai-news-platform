<?php
namespace Tests\Feature;
use App\Hosting\HostingPayments;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
final class HostingPaymentsTest extends TestCase{
 use RefreshDatabase;
 public function test_test_checkout_and_signed_webhook_never_settle_real_statement():void{
  $this->seed();$site=Website::firstOrFail();
  $c=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$site->id,'monthly_price_pence'=>1500,'created_at'=>now(),'updated_at'=>now()]);
  $i=DB::table('hosting_invoices')->insertGetId(['hosting_contract_id'=>$c,'period_start'=>'2026-12-01','period_end'=>'2027-01-01','amount_pence'=>1500,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
  config(['hosting.stripe_secret'=>'sk_test_example','hosting.stripe_webhook_secret'=>'whsec_example','hosting.stripe_test_enabled'=>true]);
  Http::fake(['https://api.stripe.com/v1/checkout/sessions'=>Http::response(['id'=>'cs_test_example','url'=>'https://checkout.stripe.com/example'])]);
  $this->assertSame('https://checkout.stripe.com/example',app(HostingPayments::class)->checkout('shared',$i,'https://localhost/platform-admin/hosting-payment/return'));
  $ref=DB::table('hosting_payment_attempts')->value('reference');
  $event=['type'=>'checkout.session.completed','livemode'=>false,'data'=>['object'=>['id'=>'cs_test_example','mode'=>'payment','livemode'=>false,'client_reference_id'=>$ref,'metadata'=>['hosting_reference'=>$ref],'payment_status'=>'paid','amount_total'=>1500,'currency'=>'gbp','payment_intent'=>'pi_test']]];
  $raw=json_encode($event);$t=time();$sig='t='.$t.',v1='.hash_hmac('sha256',$t.'.'.$raw,'whsec_example');
  $url='https://localhost/platform-admin/hosting-payment/webhook';
  for($n=0;$n<2;$n++)$this->call('POST',$url,[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>$sig],$raw)->assertOk();
  $this->assertDatabaseHas('hosting_payment_attempts',['reference'=>$ref,'state'=>'test_paid']);
  $this->assertDatabaseHas('hosting_invoices',['id'=>$i,'state'=>'open']);
 }
}
