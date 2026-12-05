<?php
namespace Tests\Feature;
use App\Billing\Credits;
use App\Models\{User,Organisation,Licence,PlanPrice,BillingOrder,PublisherAiCredential,AiCreditEntry};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
class BillingTest extends TestCase {
 use RefreshDatabase;
 private function owner():array{
  $this->seed();$org=Organisation::firstOrFail();$site=$org->websites()->firstOrFail();
  $user=User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'testing-password-123']);
  $site->members()->attach($user->id,['role'=>'owner']);
  return [$org,$site,$user];
 }
 private function enableStripe():void{
  config(['billing.test_enabled'=>true,'billing.stripe_secret'=>'sk_test_fake','billing.webhook_secret'=>'whsec_fake']);
 }
 private function event(BillingOrder $order,array $changes=[],bool $valid=true){
  $session=array_merge(['id'=>$order->stripe_session,'mode'=>'payment','livemode'=>false,'payment_status'=>'paid','payment_intent'=>'pi_test_'.$order->id,'amount_total'=>$order->amount_minor,'currency'=>strtolower($order->currency),'client_reference_id'=>$order->reference,'metadata'=>['order_reference'=>$order->reference]],$changes);
  $payload=json_encode(['id'=>'evt_test','livemode'=>false,'type'=>'checkout.session.completed','data'=>['object'=>$session]]);
  $t=time();$signature=hash_hmac('sha256',$t.'.'.$payload,$valid?'whsec_fake':'wrong');
  return $this->call('POST','http://localhost/platform-admin/stripe/webhook',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>'t='.$t.',v1='.$signature],$payload);
 }
 public function test_owner_only_and_encrypted_byok():void{
  [$org,$site,$owner]=$this->owner();$editor=User::create(['name'=>'Editor','email'=>'edit@example.test','password'=>'testing-password-123']);$site->members()->attach($editor->id,['role'=>'editor']);
  $url='http://'.$site->domain.'/newsroom/billing';
  $this->actingAs($editor)->get($url)->assertForbidden();
  $this->actingAs($owner)->post($url.'/credentials',['mode'=>'byok','openai_key'=>'fake-private-api-key','speech_key'=>'fake-speech-key','speech_region'=>'uksouth'])->assertRedirect();
  $keys=PublisherAiCredential::where('organisation_id',$org->id)->firstOrFail();
  $this->assertSame('fake-private-api-key',$keys->openai_key);
  $this->assertNotSame('fake-private-api-key',DB::table('publisher_ai_credentials')->where('organisation_id',$org->id)->value('openai_key'));
  $this->get($url)->assertOk()->assertDontSee('fake-private-api-key')->assertDontSee('fake-speech-key');
  $this->get('http://unknown.example.test/newsroom/billing')->assertNotFound();
 }
 public function test_test_credit_purchase_is_idempotent_and_validated():void{
  [$org,$site,$owner]=$this->owner();$this->enableStripe();
  Http::preventStrayRequests();Http::fake(['api.stripe.com/v1/checkout/sessions'=>Http::response(['id'=>'cs_test_credits','url'=>'https://checkout.stripe.com/c/pay/test'])]);
  $this->actingAs($owner)->post('http://'.$site->domain.'/newsroom/billing/checkout',['purpose'=>'credits','selection'=>'small'])->assertRedirect('https://checkout.stripe.com/c/pay/test');
  $o=BillingOrder::firstOrFail();
  $this->event($o,[],false)->assertStatus(400);
  $this->event($o,['amount_total'=>1])->assertStatus(400);
  $this->assertSame(0,app(Credits::class)->balance($org->id));
  $this->event($o)->assertOk();$this->event($o)->assertOk();
  $this->assertSame('paid',$o->fresh()->status);$this->assertSame(100,app(Credits::class)->balance($org->id));$this->assertSame(1,AiCreditEntry::count());
 }
 public function test_fixed_term_can_convert_to_lifetime():void{
  [$org,$site,$owner]=$this->owner();$this->enableStripe();
  $lic=$org->licence;$lic->update(['kind'=>'subscription','ends_at'=>now()->subDay(),'ai_mode'=>'disabled']);
  $price=PlanPrice::create(['plan_id'=>$lic->plan_id,'currency'=>'GBP','period'=>'lifetime','amount_minor'=>14900]);
  Http::preventStrayRequests();Http::fake(['api.stripe.com/v1/checkout/sessions'=>Http::response(['id'=>'cs_test_lifetime','url'=>'https://checkout.stripe.com/c/pay/test'])]);
  $this->actingAs($owner)->post('http://'.$site->domain.'/newsroom/billing/checkout',['purpose'=>'software','selection'=>(string)$price->id])->assertRedirect();
  $o=BillingOrder::firstOrFail();$this->event($o)->assertOk();$this->event($o)->assertOk();
  $this->assertSame('lifetime',$lic->fresh()->kind);$this->assertNull($lic->fresh()->ends_at);
 }
 public function test_live_checkout_cannot_be_enabled_in_testing_or_staging():void{
  config(['billing.live_enabled'=>true,'billing.stripe_secret'=>'sk_live_fake','billing.webhook_secret'=>'whsec_fake','lnn.deployment_role'=>'staging']);
  $this->assertFalse(app(\App\Billing\StripeCheckout::class)->enabled());
  config(['lnn.deployment_role'=>'production']);
  $this->assertFalse(app(\App\Billing\StripeCheckout::class)->enabled());
 }
 public function test_credit_debit_cannot_exceed_balance():void{
  [$org]=$this->owner();$this->enableStripe();config(['billing.allow_test_ai'=>true]);$org->licence->update(['ai_mode'=>'prepaid']);
  AiCreditEntry::create(['organisation_id'=>$org->id,'units'=>2,'reference'=>'test-grant','reason'=>'test','test_mode'=>true]);
  app(Credits::class)->reserve($org->id,'translation','usage:one');
  $this->assertSame(0,app(Credits::class)->balance($org->id));
  $this->expectException(ValidationException::class);
  app(Credits::class)->reserve($org->id,'summary','usage:two');
 }
}
