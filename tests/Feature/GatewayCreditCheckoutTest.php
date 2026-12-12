<?php
namespace Tests\Feature;
use App\Billing\{GatewayWallet,StripeCheckout};
use App\Models\{BillingOrder,Organisation,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class GatewayCreditCheckoutTest extends TestCase{
 use RefreshDatabase;
 private function order():BillingOrder{
  $org=Organisation::create(['name'=>'Credit buyer','slug'=>'credit-buyer']);
  $user=User::create(['name'=>'Test publisher owner','email'=>'credit-test@example.com','password'=>'fixture-password-only','role'=>'editor']);
  return BillingOrder::create(['reference'=>(string)Str::uuid(),'organisation_id'=>$org->id,'user_id'=>$user->id,'purpose'=>'gateway_credits','currency'=>'GBP','amount_minor'=>1000,'credits'=>1000,'status'=>'pending','stripe_session'=>'cs_live_example','test_mode'=>false]);
 }
 private function requestFor(BillingOrder $order,array $changes=[]):Request{
  $session=array_replace(['id'=>$order->stripe_session,'client_reference_id'=>$order->reference,'metadata'=>['order_reference'=>$order->reference],'payment_status'=>'paid','mode'=>'payment','livemode'=>true,'amount_total'=>1000,'currency'=>'gbp','payment_intent'=>'pi_testexample'],$changes);
  $body=json_encode(['type'=>'checkout.session.completed','livemode'=>true,'data'=>['object'=>$session]],JSON_THROW_ON_ERROR);
  $t=time();$sig=hash_hmac('sha256',$t.'.'.$body,'whsec_test');
  return Request::create('/platform-admin/stripe/webhook','POST',[],[],[],['HTTP_STRIPE_SIGNATURE'=>'t='.$t.',v1='.$sig],$body);
 }
 private function service():StripeCheckout{
  config(['billing.webhook_secret'=>'whsec_test']);
  return new class extends StripeCheckout{public function gatewayLiveEnabled():bool{return true;}};
 }
 public function test_live_payment_is_idempotent_and_credits_existing_wallet():void{
  $order=$this->order();$service=$this->service();
  $service->webhook($this->requestFor($order));$service->webhook($this->requestFor($order));
  $this->assertSame('paid',$order->fresh()->status);
  $this->assertSame(1000,app(GatewayWallet::class)->balance($order->organisation_id));
  $this->assertSame(1,DB::table('gateway_credit_entries')->where('organisation_id',$order->organisation_id)->count());
 }
 public function test_mismatched_amount_is_rejected_without_credit():void{
  $order=$this->order();$service=$this->service();
  try{$service->webhook($this->requestFor($order,['amount_total'=>500]));$this->fail('Expected rejection');}
  catch(HttpException $e){$this->assertSame(400,$e->getStatusCode());}
  $this->assertSame(0,app(GatewayWallet::class)->balance($order->organisation_id));
  $this->assertSame('pending',$order->fresh()->status);
 }
 public function test_live_checkout_is_disabled_in_test_environment():void{
  config(['billing.gateway_live_enabled'=>true,'billing.stripe_secret'=>'sk_live_fake','billing.webhook_secret'=>'whsec_fake','lnn.deployment_role'=>'production']);
  $this->assertFalse(app(StripeCheckout::class)->gatewayLiveEnabled());
 }
}
