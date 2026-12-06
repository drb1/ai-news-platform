<?php
namespace Tests\Feature;

use App\Hosting\{HostingAutopay,VpsBilling};
use App\Models\{CustomerAccount,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

final class StripePaymentJourneyAcceptanceTest extends TestCase{
 use RefreshDatabase;
 private const ROOT='https://localhost/platform-admin';
 private const CUSTOMER=self::ROOT.'/customer';
 private function webhook(array $object,string $type,bool $valid=true){
  $raw=json_encode(['type'=>$type,'livemode'=>false,'data'=>['object'=>$object]],JSON_THROW_ON_ERROR);
  $stamp=time();$sig=$valid?hash_hmac('sha256',$stamp.'.'.$raw,'whsec_fixture'):str_repeat('0',64);
  return $this->call('POST',self::ROOT.'/hosting-payment/webhook',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>'t='.$stamp.',v1='.$sig],$raw);
 }
 public function test_vps_consent_decline_reconciliation_checkout_replay_and_revocation():void{
  config(['remote.mode'=>false,'hosting.stripe_secret'=>'sk_test_fixture','hosting.stripe_webhook_secret'=>'whsec_fixture','hosting.stripe_test_enabled'=>true,'hosting.stripe_live_enabled'=>false,'hosting.autopay_test_enabled'=>true,'hosting.autopay_live_enabled'=>false,'commercial.notifications_enabled'=>false]);
  $this->travelTo(\Carbon\Carbon::parse('2026-12-06 12:00:00','UTC'));
  Http::preventStrayRequests();
  $buyer=CustomerAccount::create(['name'=>'Payment buyer','email'=>'payment-journey@example.test','password'=>'fixture-password-123']);
  $other=CustomerAccount::create(['name'=>'Unrelated customer','email'=>'payment-other@example.test','password'=>'fixture-password-123']);
  $operator=User::create(['name'=>'Payment operator','email'=>'payment-operator@example.test','password'=>'fixture-password-123','role'=>'platform_admin']);
  $pool=DB::table('hosting_pools')->insertGetId(['name'=>'Synthetic pool','provider'=>'manual','cpu'=>8,'ram_mib'=>16384,'disk_gib'=>200,'ipv4'=>2,'monthly_cost_pence'=>699,'created_at'=>now(),'updated_at'=>now()]);
  $first=now('UTC')->addMonth()->toDateString();
  $allocation=DB::table('hosting_allocations')->insertGetId(['hosting_pool_id'=>$pool,'label'=>'Synthetic VPS','kind'=>'resale','state'=>'confirmed','cpu'=>2,'ram_mib'=>4096,'disk_gib'=>50,'ipv4'=>1,'monthly_price_pence'=>1299,'provider_reference'=>'fixture-vps','billing_interval'=>'monthly','next_bill_on'=>$first,'created_at'=>now(),'updated_at'=>now()]);
  DB::table('customer_allocations')->insert(['customer_account_id'=>$buyer->id,'hosting_allocation_id'=>$allocation]);
  $intentState='requires_action';$wrongAmount=false;
  $mandateRef=fn()=>DB::table('hosting_autopay_mandates')->value('reference');
  $paymentRef=fn()=>DB::table('hosting_payment_attempts')->where('method','autopay')->value('reference');
  $intent=function()use(&$intentState,&$wrongAmount,$paymentRef){return ['id'=>'pi_fixture_recurring','livemode'=>false,'metadata'=>['hosting_autopay'=>$paymentRef()],'customer'=>'cus_fixture','payment_method'=>'pm_fixture','amount'=>$wrongAmount?1300:1299,'amount_received'=>0,'currency'=>'gbp','status'=>$intentState];};
  Http::fake([
   'https://api.stripe.com/v1/customers'=>Http::response(['id'=>'cus_fixture','livemode'=>false]),
   'https://api.stripe.com/v1/checkout/sessions'=>function($r){return $r['mode']==='setup'?Http::response(['id'=>'cs_test_setup_fixture','url'=>'https://checkout.stripe.com/setup_fixture']):Http::response(['id'=>'cs_test_payment_fixture','url'=>'https://checkout.stripe.com/payment_fixture']);},
   'https://api.stripe.com/v1/checkout/sessions/cs_test_setup_fixture'=>fn()=>Http::response(['id'=>'cs_test_setup_fixture','status'=>'complete','mode'=>'setup','livemode'=>false,'customer'=>'cus_fixture','client_reference_id'=>$mandateRef(),'metadata'=>['hosting_mandate'=>$mandateRef()],'setup_intent'=>'seti_fixture']),
   'https://api.stripe.com/v1/setup_intents/seti_fixture'=>fn()=>Http::response(['id'=>'seti_fixture','status'=>'succeeded','usage'=>'off_session','livemode'=>false,'customer'=>'cus_fixture','metadata'=>['hosting_mandate'=>$mandateRef()],'payment_method'=>'pm_fixture']),
   'https://api.stripe.com/v1/payment_intents'=>fn()=>Http::response(['error'=>['code'=>'authentication_required','payment_intent'=>$intent()]],402),
   'https://api.stripe.com/v1/payment_intents/pi_fixture_recurring'=>fn()=>Http::response($intent()),
  ]);
  $data=['kind'=>'vps','service'=>$allocation,'amount'=>1299,'interval'=>'monthly','first_period'=>$first,'consent'=>1];
  $this->actingAs($other,'customer')->post(self::CUSTOMER.'/autopay',$data)->assertSessionHasErrors('autopay');
  $this->actingAs($buyer,'customer')->post(self::CUSTOMER.'/autopay',array_replace($data,['consent'=>0]))->assertSessionHasErrors('consent');
  Http::assertNothingSent();
  $this->post(self::CUSTOMER.'/autopay',$data)->assertRedirect('https://checkout.stripe.com/setup_fixture');
  $mandate=DB::table('hosting_autopay_mandates')->sole();
  $this->assertSame('awaiting',$mandate->state);
  $this->assertSame(0,app(HostingAutopay::class)->collect());
  $this->actingAs($other,'customer')->post(self::CUSTOMER.'/autopay/'.$mandate->id.'/finish')->assertSessionHasErrors('autopay');
  Http::assertSentCount(2);
  $this->actingAs($buyer,'customer')->post(self::CUSTOMER.'/autopay/'.$mandate->id.'/finish')->assertRedirect()->assertSessionHasNoErrors();
  $this->assertDatabaseHas('hosting_autopay_mandates',['id'=>$mandate->id,'state'=>'active']);
  Http::assertSentCount(4);
  // Simulate an old unpaid statement; authorisation never catches up arrears.
  $old=DB::table('hosting_vps_invoices')->insertGetId(['hosting_allocation_id'=>$allocation,'period_start'=>now('UTC')->toDateString(),'period_end'=>$first,'amount_pence'=>1299,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
  $this->travelTo(\Carbon\Carbon::parse($first.' 12:00:00','UTC'));
  $this->assertSame(1,app(VpsBilling::class)->issueDue());
  $invoice=DB::table('hosting_vps_invoices')->where('period_start',$first)->sole();
  $svc=app(HostingAutopay::class);
  $this->assertSame(1,$svc->collect());$this->assertSame(0,$svc->collect());
  $attempt=DB::table('hosting_payment_attempts')->sole();
  $this->assertDatabaseHas('hosting_payment_attempts',['id'=>$attempt->id,'kind'=>'vps','invoice_id'=>$invoice->id,'method'=>'autopay','state'=>'review','test_mode'=>true]);
  $this->assertDatabaseMissing('hosting_payment_attempts',['kind'=>'vps','invoice_id'=>$old]);
  Http::assertSentCount(5);
  Http::assertSent(fn($r)=>$r->url()==='https://api.stripe.com/v1/payment_intents'&&$r['off_session']==='true'&&$r['confirm']==='true'&&(int)$r['amount']===1299&&$r->hasHeader('Idempotency-Key','hosting-autopay-'.$attempt->reference));
  $checkout=self::CUSTOMER.'/statements/vps/'.$invoice->id.'/checkout';
  $this->actingAs($other,'customer')->post($checkout)->assertNotFound();
  $this->actingAs($buyer,'customer')->post($checkout)->assertSessionHasErrors('payment');
  Http::assertSentCount(5);
  // Incorrect reconciliation is rejected; a verified cancellation permits a new checkout.
  $reconcile=self::ROOT.'/hosting-payment/attempts/'.$attempt->id.'/reconcile';
  $this->actingAs($operator,'platform');
  $wrongAmount=true;
  $this->post($reconcile,['confirmed'=>1,'session'=>'pi_fixture_recurring'])->assertSessionHasErrors('payment');
  $this->assertDatabaseHas('hosting_payment_attempts',['id'=>$attempt->id,'state'=>'review']);
  $wrongAmount=false;$intentState='canceled';
  $this->post($reconcile,['confirmed'=>1,'session'=>'pi_fixture_recurring'])->assertRedirect()->assertSessionHasNoErrors();
  $this->assertDatabaseHas('hosting_payment_attempts',['id'=>$attempt->id,'state'=>'cancelled']);
  $this->assertSame(0,$svc->collect());
  $this->actingAs($buyer,'customer')->post($checkout)->assertRedirect('https://checkout.stripe.com/payment_fixture');
  $manual=DB::table('hosting_payment_attempts')->where('method','checkout')->sole();
  $session=['id'=>'cs_test_payment_fixture','mode'=>'payment','livemode'=>false,'client_reference_id'=>$manual->reference,'metadata'=>['hosting_reference'=>$manual->reference],'payment_status'=>'paid','status'=>'complete','amount_total'=>1299,'currency'=>'gbp','payment_intent'=>'pi_fixture_manual'];
  $this->webhook($session,'checkout.session.completed',false)->assertStatus(400);
  $this->webhook(array_replace($session,['amount_total'=>1300]),'checkout.session.completed')->assertStatus(400);
  $this->webhook($session,'checkout.session.completed')->assertOk();
  $this->webhook($session,'checkout.session.completed')->assertOk();
  $this->webhook(array_replace($session,['status'=>'expired','payment_status'=>'unpaid']),'checkout.session.expired')->assertOk();
  $this->assertDatabaseHas('hosting_payment_attempts',['id'=>$manual->id,'state'=>'test_paid']);
  $this->assertDatabaseCount('hosting_payment_attempts',2);
  $this->assertDatabaseHas('hosting_vps_invoices',['id'=>$invoice->id,'state'=>'open','paid_at'=>null]);
  $this->assertDatabaseHas('hosting_vps_invoices',['id'=>$old,'state'=>'open','paid_at'=>null]);
  $this->actingAs($other,'customer')->post(self::CUSTOMER.'/autopay/'.$mandate->id.'/revoke',['confirmed'=>1])->assertNotFound();
  $this->actingAs($buyer,'customer')->post(self::CUSTOMER.'/autopay/'.$mandate->id.'/revoke',['confirmed'=>1])->assertRedirect()->assertSessionHasNoErrors();
  $this->assertDatabaseHas('hosting_autopay_mandates',['id'=>$mandate->id,'state'=>'revoked']);
  $this->travelTo(\Carbon\Carbon::parse($first.' 12:00:00','UTC')->addMonth());
  $this->assertSame(1,app(VpsBilling::class)->issueDue());
  $this->assertSame(0,$svc->collect());
  $this->assertDatabaseCount('hosting_vps_invoices',3);
  $this->assertDatabaseCount('hosting_payment_attempts',2);
  $this->assertSame(0,DB::table('hosting_vps_invoices')->where('state','paid')->count());
  Http::assertSentCount(8);
 }
}
