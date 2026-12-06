<?php
namespace Tests\Feature;
use App\Hosting\HostingPayments;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
final class HostingPaymentFailureTest extends TestCase{
 use RefreshDatabase;
 private function invoice():int{
  $this->seed();$s=Website::firstOrFail();
  config(['hosting.stripe_secret'=>'sk_test_example','hosting.stripe_webhook_secret'=>'whsec_example','hosting.stripe_test_enabled'=>true,'hosting.stripe_live_enabled'=>false]);
  $c=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$s->id,'monthly_price_pence'=>1500,'created_at'=>now(),'updated_at'=>now()]);
  return DB::table('hosting_invoices')->insertGetId(['hosting_contract_id'=>$c,'period_start'=>'2026-12-01','period_end'=>'2027-01-01','amount_pence'=>1500,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
 }
 private function send(array $event,bool $valid=true,int $offset=0){
  $raw=json_encode($event,JSON_THROW_ON_ERROR);$stamp=time()+$offset;$signature='t='.$stamp.',v1='.($valid?hash_hmac('sha256',$stamp.'.'.$raw,'whsec_example'):str_repeat('0',64));
  return $this->call('POST','https://localhost/platform-admin/hosting-payment/webhook',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>$signature],$raw);
 }
 public function test_uncertain_checkout_is_not_retried_or_manually_settled_in_live_mode():void{
  $i=$this->invoice();
  Http::fake(['https://api.stripe.com/v1/checkout/sessions'=>Http::response([],503)]);
  $svc=app(HostingPayments::class);$url='https://localhost/platform-admin/hosting-payment/return';
  for($n=0;$n<2;$n++){
   try{$svc->checkout('shared',$i,$url);$this->fail('Uncertain checkout accepted');}catch(\RuntimeException){}
  }
  Http::assertSentCount(1);$this->assertDatabaseCount('hosting_payment_attempts',1);
  $this->assertDatabaseHas('hosting_payment_attempts',['invoice_id'=>$i,'state'=>'submitted','test_mode'=>true]);
  $this->assertDatabaseHas('hosting_invoices',['id'=>$i,'state'=>'open']);
  // Model an unresolved live attempt without performing any external live operation.
  DB::table('hosting_payment_attempts')->where('invoice_id',$i)->update(['test_mode'=>false]);
  $this->expectException(\RuntimeException::class);HostingPayments::assertManualAllowed('shared',$i);
 }
 public function test_webhook_signature_amount_mode_and_expiration_are_checked_before_retry():void{
  $i=$this->invoice();
  Http::fake(['https://api.stripe.com/v1/checkout/sessions'=>Http::sequence()->push(['id'=>'cs_test_first','url'=>'https://checkout.stripe.com/first'])->push(['id'=>'cs_test_second','url'=>'https://checkout.stripe.com/second'])]);
  $svc=app(HostingPayments::class);$url='https://localhost/platform-admin/hosting-payment/return';$svc->checkout('shared',$i,$url);
  $ref=DB::table('hosting_payment_attempts')->value('reference');
  $session=['id'=>'cs_test_first','mode'=>'payment','livemode'=>false,'client_reference_id'=>$ref,'metadata'=>['hosting_reference'=>$ref],'payment_status'=>'unpaid','status'=>'expired','amount_total'=>1500,'currency'=>'gbp'];
  $event=['type'=>'checkout.session.expired','livemode'=>false,'data'=>['object'=>$session]];
  $this->send($event,false)->assertStatus(400);
  $this->send($event,true,-600)->assertStatus(400);
  $bad=$event;$bad['data']['object']['amount_total']=1400;$this->send($bad)->assertStatus(400);
  $bad=$event;$bad['data']['object']['payment_status']='paid';$this->send($bad)->assertStatus(400);
  $bad=$event;$bad['livemode']=true;$this->send($bad)->assertStatus(400);
  $this->assertDatabaseHas('hosting_payment_attempts',['reference'=>$ref,'state'=>'pending']);
  try{$svc->checkout('shared',$i,$url);$this->fail('Premature retry allowed');}catch(\RuntimeException){}
  Http::assertSentCount(1);
  $this->send($event)->assertOk();$this->send($event)->assertOk();
  $this->assertDatabaseHas('hosting_payment_attempts',['reference'=>$ref,'state'=>'expired']);
  $this->assertSame('https://checkout.stripe.com/second',$svc->checkout('shared',$i,$url));
  $this->assertDatabaseCount('hosting_payment_attempts',2);$this->assertDatabaseHas('hosting_invoices',['id'=>$i,'state'=>'open']);
 }
}
