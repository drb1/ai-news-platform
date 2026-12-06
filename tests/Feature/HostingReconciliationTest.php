<?php
namespace Tests\Feature;
use App\Hosting\HostingPayments;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
final class HostingReconciliationTest extends TestCase{
 use RefreshDatabase;
 public function test_verified_stripe_reconciliation_does_not_settle_test_payment():void{
  $this->seed();$s=Website::firstOrFail();$c=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$s->id,'monthly_price_pence'=>1500,'created_at'=>now(),'updated_at'=>now()]);
  $i=DB::table('hosting_invoices')->insertGetId(['hosting_contract_id'=>$c,'period_start'=>'2026-12-01','period_end'=>'2027-01-01','amount_pence'=>1500,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
  $ref=(string)\Illuminate\Support\Str::uuid();$id=DB::table('hosting_payment_attempts')->insertGetId(['reference'=>$ref,'kind'=>'shared','invoice_id'=>$i,'amount_pence'=>1500,'test_mode'=>true,'state'=>'submitted','created_at'=>now(),'updated_at'=>now()]);
  config(['hosting.stripe_secret'=>'sk_test_example','hosting.stripe_webhook_secret'=>'whsec_example','hosting.stripe_test_enabled'=>true,'hosting.stripe_live_enabled'=>false]);
  Http::fake(['https://api.stripe.com/v1/checkout/sessions/cs_test_recovered'=>Http::response(['id'=>'cs_test_recovered','mode'=>'payment','livemode'=>false,'client_reference_id'=>$ref,'metadata'=>['hosting_reference'=>$ref],'payment_status'=>'paid','status'=>'complete','amount_total'=>1500,'currency'=>'gbp','payment_intent'=>'pi_recovered'])]);
  $this->assertSame('test_paid',app(HostingPayments::class)->reconcile($id,'cs_test_recovered'));
  $this->assertDatabaseHas('hosting_invoices',['id'=>$i,'state'=>'open']);
  $this->assertDatabaseHas('hosting_payment_attempts',['id'=>$id,'state'=>'test_paid','stripe_session'=>'cs_test_recovered']);
 }
}
