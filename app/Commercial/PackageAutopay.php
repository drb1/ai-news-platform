<?php
namespace App\Commercial;

use App\Billing\StripeCheckout;
use App\Hosting\HostingAutopay;
use App\Models\{BillingOrder,CustomerAccount,Organisation};
use Illuminate\Support\Facades\{DB,Http,Log};
use Illuminate\Support\Str;

/** Uses the existing hosting mandate and billing order. Never replays an uncertain charge. */
final class PackageAutopay{
 public function enabled():bool{
  // The existing hosting SetupIntent and central billing PaymentIntent must use
  // the same Stripe account. Do not try a card against different credentials.
  $key=(string)config('billing.stripe_secret');
  return config('billing.package_autopay_enabled')&&app(StripeCheckout::class)->renewalLiveEnabled()
   &&app(HostingAutopay::class)->mode()==='live'&&$key!==''&&hash_equals($key,(string)config('hosting.stripe_secret'));
 }
 private function api(){return Http::withToken(config('billing.stripe_secret'))->asForm()->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false]);}
 private function valid(mixed $value,string $prefix):bool{return is_string($value)&&strlen($value)<=255&&preg_match('/^'.preg_quote($prefix,'/').'[A-Za-z0-9_]+$/D',$value)===1;}
 public function service(int $customer,int $id,bool $lock=false):object{
  abort_unless($this->enabled(),503);
  $terms=app(PackageRenewal::class)->mandateTerms($customer,$id,$lock);
  abort_if(isset($terms['next_quote']),409,'Plan changes require a separately confirmed renewal.');
  return (object)['id'=>$id,'label'=>($terms['contract_id']?'Combined publishing package #':'Software subscription #').$id,'billing_interval'=>$terms['period'],'next_bill_on'=>$terms['start'],'monthly_price_pence'=>$terms['total'],'combined_amount'=>$terms['total']];
 }
 public function services(int $customer):array{
  if(!$this->enabled())return [];
  $result=[];
  foreach(DB::table('commercial_orders')->where('customer_account_id',$customer)->where('status','fulfilled')->whereNotNull('package_quote')->orderBy('id')->limit(100)->pluck('id') as $id){
   try{$result[]=$this->service($customer,(int)$id);}catch(\Throwable){}
  }
  return $result;
 }
 /** Returns true only when a new submission has been durably reserved. */
 public function submit(object $mandate):bool{
  if(!$this->enabled()||$mandate->kind!=='package'||$mandate->test_mode)return false;
  $reservation=DB::transaction(function()use($mandate){
   $customer=CustomerAccount::lockForUpdate()->find($mandate->customer_account_id);
   if(!$customer||!$customer->active||$customer->setup_hash!==null||!CustomerSecurity::verified($customer))return null;
   try{$service=$this->service((int)$customer->id,(int)$mandate->service_id,true);}catch(\Throwable){return null;}
   $m=DB::table('hosting_autopay_mandates')->where('id',$mandate->id)->lockForUpdate()->first();
   if(!$m||$m->state!=='active'||$m->test_mode||$m->kind!=='package'||(int)$m->customer_account_id!==(int)$customer->id||(int)$m->service_id!==(int)$service->id
    ||$m->interval!==$service->billing_interval||(int)$m->amount_pence!==$service->combined_amount||$service->next_bill_on!==now('UTC')->toDateString()||$service->next_bill_on<$m->first_period||!$this->valid($m->stripe_customer,'cus_')||!$this->valid($m->stripe_method,'pm_'))return null;
   try{$payment=app(PackageRenewal::class)->create($customer,(int)$m->service_id,$service->next_bill_on,(int)$m->amount_pence,(int)$m->id);return [$payment,$m];}
   catch(\Symfony\Component\HttpKernel\Exception\HttpException){return null;}
  },3);
  if(!$reservation)return false;
  [$payment,$mandate]=$reservation;
  // Reservation is committed before any external call. A crash or timeout
  // leaves an outstanding order, never a new charge on the next scheduler tick.
  try{
   $pi=$this->api()->withHeaders(['Idempotency-Key'=>'package-autopay-'.$payment->reference])->post('https://api.stripe.com/v1/payment_intents',[
    'amount'=>$payment->amount_minor,'currency'=>'gbp','customer'=>$mandate->stripe_customer,'payment_method'=>$mandate->stripe_method,'payment_method_types'=>['card'],'off_session'=>'true','confirm'=>'true',
    'metadata'=>['order_reference'=>$payment->reference,'package_autopay'=>(string)$mandate->reference]
   ])->json();
   $intent=$pi['error']['payment_intent']??$pi;
   if(is_array($intent)&&$this->valid($intent['id']??null,'pi_'))$this->reconcile($payment,$intent['id']);
   else $this->notifyUncertain($payment);
  }catch(\Throwable){$this->notifyUncertain($payment);Log::warning('Package automatic payment needs reconciliation',['billing_order_id'=>$payment->id]);}
  return true;
 }
 private function notifyUncertain(BillingOrder $payment):void{
  $customer=DB::table('commercial_orders')->where('id',$payment->commercial_order_id)->value('customer_account_id');
  if($customer)app(CustomerNotices::class)->operator((int)$customer,'package-autopay-uncertain:'.$payment->id,'Automatic renewal needs reconciliation','Billing order #'.$payment->id.' was submitted; confirm its Stripe status before allowing another payment.');
 }
 /** Only authenticated Stripe GET results can settle an automatic renewal. */
 public function reconcile(BillingOrder $payment,string $intentId):string{
  abort_unless(app(StripeCheckout::class)->gatewaySettlementEnabled()&&$this->valid($intentId,'pi_'),409);
  return DB::transaction(function()use($payment,$intentId){
   Organisation::lockForUpdate()->findOrFail($payment->organisation_id);
   $o=BillingOrder::lockForUpdate()->findOrFail($payment->id);
   abort_unless($o->purpose==='publisher_renewal'&&!$o->test_mode&&$o->currency==='GBP'&&$o->hosting_autopay_mandate_id&&!$o->stripe_session&&(!$o->stripe_payment||$o->stripe_payment===$intentId),409);
   $m=DB::table('hosting_autopay_mandates')->where('id',$o->hosting_autopay_mandate_id)->first();
   abort_unless($m&&$m->kind==='package'&&!$m->test_mode&&(int)$m->service_id===(int)$o->commercial_order_id&&(int)$m->amount_pence===$o->amount_minor&&$m->interval===$o->period,409);
   if($o->status==='paid')return 'paid';
   $pi=$this->api()->get('https://api.stripe.com/v1/payment_intents/'.$intentId)->throw()->json();
   abort_unless(is_array($pi)&&($pi['id']??null)===$intentId&&($pi['livemode']??null)===true&&($pi['metadata']['order_reference']??null)===$o->reference&&($pi['metadata']['package_autopay']??null)===$m->reference
    &&($pi['customer']??null)===$m->stripe_customer&&($pi['payment_method']??null)===$m->stripe_method&&($pi['amount']??null)===$o->amount_minor&&($pi['currency']??null)==='gbp'
    &&!BillingOrder::where('stripe_payment',$intentId)->where('id','!=',$o->id)->exists(),409,'Payment identity or amount mismatch.');
   $customer=(int)$m->customer_account_id;$notices=app(CustomerNotices::class);
   $status=$pi['status']??null;
   if($status==='succeeded'){
    abort_unless(($pi['amount_received']??null)===$o->amount_minor&&in_array($o->status,['pending','review'],true),409);
    $o->update(['status'=>'pending','stripe_payment'=>$intentId,'paid_at'=>now()]);
    app(PackageRenewal::class)->activate($o);
    $o->update(['status'=>'paid']);
    $notices->operator($customer,'package-autopay-paid:'.$o->id,'Publishing subscription renewed','Automatic renewal payment confirmed. Billing order #'.$o->id.'.');
   }elseif($status==='canceled'&&($pi['amount_received']??null)===0){
    $o->update(['status'=>'expired','stripe_payment'=>$intentId]);
    $notices->queue($customer,'package-autopay-canceled:'.$o->id,'Automatic renewal not completed','Your automatic payment was canceled. Review your subscription and pay manually if required.');
   }else{
    abort_unless(in_array($status,['processing','requires_payment_method','requires_action','requires_confirmation','requires_capture'],true),409);
    $o->update(['status'=>'review','stripe_payment'=>$intentId]);
    $notices->queue($customer,'package-autopay-review:'.$o->id,'Renewal payment needs attention','Your automatic renewal has not been confirmed. Contact support before attempting another payment.');
    $notices->operator($customer,'package-autopay-review:'.$o->id,'Automatic renewal needs attention','Review billing order #'.$o->id.' in Stripe before allowing another payment.');
   }
   return $o->status;
  },3);
 }
 /** A customer may abandon a verified failed/action-required intent before
  * opening a new manual checkout. Never cancel processing or successful funds. */
 public function cancelFailed(int $customer,int $commercialId,int $billingId):void{
  abort_unless(app(StripeCheckout::class)->gatewaySettlementEnabled(),503);
  $payment=DB::transaction(function()use($customer,$commercialId,$billingId){
   $order=app(SubscriptionLifecycle::class)->owned($customer,$commercialId);
   $o=BillingOrder::where('id',$billingId)->where('commercial_order_id',$commercialId)->where('organisation_id',$order->provisioned_organisation_id)->where('purpose','publisher_renewal')->where('test_mode',false)->where('status','review')->whereNotNull('hosting_autopay_mandate_id')->lockForUpdate()->first();
   abort_unless($o&&$this->valid($o->stripe_payment,'pi_'),409);
   $m=DB::table('hosting_autopay_mandates')->where('id',$o->hosting_autopay_mandate_id)->where('customer_account_id',$customer)->where('kind','package')->where('service_id',$commercialId)->first();abort_unless($m,403);
   $pi=$this->api()->get('https://api.stripe.com/v1/payment_intents/'.$o->stripe_payment)->throw()->json();
   abort_unless(($pi['id']??null)===$o->stripe_payment&&($pi['livemode']??null)===true&&($pi['metadata']['order_reference']??null)===$o->reference&&($pi['metadata']['package_autopay']??null)===$m->reference&&($pi['customer']??null)===$m->stripe_customer&&($pi['amount']??null)===$o->amount_minor&&($pi['currency']??null)==='gbp'&&($pi['amount_received']??null)===0,409);
   if(($pi['status']??null)!=='canceled'){
    abort_unless(in_array($pi['status']??null,['requires_action','requires_payment_method','requires_confirmation'],true),409,'Payment is not safely cancelable.');
    $this->api()->withHeaders(['Idempotency-Key'=>'cancel-package-'.$o->reference])->post('https://api.stripe.com/v1/payment_intents/'.$o->stripe_payment.'/cancel',['cancellation_reason'=>'requested_by_customer'])->throw();
   }
   return $o;
  },1);
  abort_unless($this->reconcile($payment,$payment->stripe_payment)==='expired',409,'Payment still requires review.');
 }
 public function event(array $pi):void{
  $ref=$pi['metadata']['order_reference']??null;
  if(!is_string($ref)||!Str::isUuid($ref)||!isset($pi['metadata']['package_autopay'])||!$this->valid($pi['id']??null,'pi_'))return;
  $order=BillingOrder::where('reference',$ref)->where('purpose','publisher_renewal')->whereNotNull('hosting_autopay_mandate_id')->where('test_mode',false)->first();
  if($order)$this->reconcile($order,$pi['id']);
 }
}
