<?php
namespace App\Billing;
use App\Models\{BillingOrder,Organisation,Licence,AiCreditEntry,PlanPrice};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
class StripeCheckout {
 public function enabled():bool{
  return app()->environment('local','testing')&&config('billing.test_enabled')&&str_starts_with((string)config('billing.stripe_secret'),'sk_test_')&&str_starts_with((string)config('billing.webhook_secret'),'whsec_');
 }
 public function gatewayLiveEnabled():bool{
  return !config('remote.mode')&&app()->environment('production')&&config('lnn.deployment_role')==='production'&&config('billing.gateway_live_enabled')&&!config('billing.test_enabled')&&str_starts_with((string)config('billing.stripe_secret'),'sk_live_')&&str_starts_with((string)config('billing.webhook_secret'),'whsec_');
 }
 public function packageLiveEnabled():bool{
  return !config('remote.mode')&&app()->environment('production')&&config('lnn.deployment_role')==='production'&&config('billing.package_live_enabled')&&!config('billing.test_enabled')&&str_starts_with((string)config('billing.stripe_secret'),'sk_live_')&&str_starts_with((string)config('billing.webhook_secret'),'whsec_');
 }
 public function gatewaySettlementEnabled():bool{
  return $this->gatewayLiveEnabled()||$this->packageLiveEnabled()||(!config('remote.mode')&&app()->environment('production')&&config('lnn.deployment_role')==='production'&&config('billing.gateway_settlement_enabled')&&!config('billing.test_enabled')&&str_starts_with((string)config('billing.stripe_secret'),'sk_live_')&&str_starts_with((string)config('billing.webhook_secret'),'whsec_'));
 }
 public function topupAmounts():array{
  $amounts=app(\App\Services\GlobalAi::class)->value('topup_amounts_minor');
  if(!is_array($amounts))return [];
  return array_values(array_unique(array_filter($amounts,fn($n)=>is_int($n)&&$n>=500&&$n<=100000)));
 }
 public function order(int $org,int $user,string $purpose,string $selection):BillingOrder{
  $live=$purpose==='gateway_credits';
  abort_unless($live?$this->gatewayLiveEnabled():$this->enabled(),503,'Checkout is not configured.');
  abort_unless(in_array($purpose,['software','credits','gateway_credits'],true),422);
  return DB::transaction(function()use($org,$user,$purpose,$selection,$live){
   Organisation::lockForUpdate()->findOrFail($org);
   $lic=Licence::where('organisation_id',$org)->with('plan')->lockForUpdate()->firstOrFail();
   if($lic->status!=='active')throw ValidationException::withMessages(['purchase'=>'Contact support about your licence.']);
   $data=['organisation_id'=>$org,'user_id'=>$user,'reference'=>(string)Str::uuid(),'purpose'=>$purpose,'test_mode'=>!$live];
   if($live){
    if(!$lic->isActive()||$lic->ai_mode!=='gateway'||(!IncludedAiAllowance::managed($lic->plan)&&!DB::table('publisher_ai_policies')->where('organisation_id',$org)->where('prepaid_required',true)->exists()))throw ValidationException::withMessages(['purchase'=>'An active managed AI licence is required.']);
    if(!ctype_digit($selection)||!in_array((int)$selection,$this->topupAmounts(),true))throw ValidationException::withMessages(['purchase'=>'Choose a current AI top-up amount.']);
    if(BillingOrder::where('organisation_id',$org)->where('purpose','gateway_credits')->where('test_mode',false)->whereIn('status',['pending','review'])->exists())throw ValidationException::withMessages(['purchase'=>'A top-up is outstanding. Reconcile it before starting another.']);
    $data+=['currency'=>'GBP','amount_minor'=>(int)$selection,'credits'=>(int)$selection];
   }elseif($purpose==='credits'){
    if(!in_array($selection,array_keys(config('billing.bundles')),true))throw ValidationException::withMessages(['purchase'=>'Unknown credit bundle.']);
    if(!$lic->isActive())throw ValidationException::withMessages(['purchase'=>'An active software licence is required.']);
    $bundle=config('billing.bundles.'.$selection);
    if(!is_array($bundle))throw ValidationException::withMessages(['purchase'=>'Unknown credit bundle.']);
    $data+=$bundle;
   }else{
    $price=PlanPrice::where('plan_id',$lic->plan_id)->where('currency','GBP')->where('amount_minor','>',0)->findOrFail((int)$selection);
    if(!$lic->plan->active||$lic->kind!=='subscription'||!in_array($price->period,['monthly','annual','lifetime'],true))throw ValidationException::withMessages(['purchase'=>'Only same-plan subscription renewal or lifetime conversion is available.']);
    if($price->period==='lifetime'&&IncludedAiAllowance::managed($lic->plan))throw ValidationException::withMessages(['purchase'=>'Managed AI cannot be converted to a lifetime licence.']);
    // One outstanding software order at a time. Operator reconciliation is required for abandoned orders.
    if(BillingOrder::where('organisation_id',$org)->where('purpose','software')->whereIn('status',['pending','review'])->exists())throw ValidationException::withMessages(['purchase'=>'A software order is outstanding. Complete it or contact support.']);
    $data+=['plan_id'=>$lic->plan_id,'period'=>$price->period,'currency'=>$price->currency,'amount_minor'=>$price->amount_minor];
   }
   return BillingOrder::create($data);
  },3);
 }
 public function session(BillingOrder $order,string $returnUrl):string {
  $live=!$order->test_mode;
  abort_unless($live?(($order->purpose==='gateway_credits'&&$this->gatewayLiveEnabled())||(in_array($order->purpose,['publisher_package','publisher_renewal'],true)&&$this->packageLiveEnabled()&&($order->purpose!=='publisher_renewal'||\App\Commercial\PublisherRenewals::enabled()))):$this->enabled(),503);
  abort_unless($order->status==='pending'&&!$order->stripe_session,409);
  $session=Http::withToken(config('billing.stripe_secret'))->withHeaders(['Idempotency-Key'=>'news-'.$order->reference])->asForm()->connectTimeout(10)->timeout(25)->withOptions(['allow_redirects'=>false])->post('https://api.stripe.com/v1/checkout/sessions',[
   'mode'=>'payment','payment_method_types'=>['card'],'adaptive_pricing'=>['enabled'=>'false'],
   'client_reference_id'=>$order->reference,'metadata'=>['order_reference'=>$order->reference],
   'payment_intent_data'=>['metadata'=>['order_reference'=>$order->reference]],
   'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>strtolower($order->currency),'unit_amount'=>$order->amount_minor,'product_data'=>['name'=>$live?(match($order->purpose){'publisher_package'=>'Publishing package first term','publisher_renewal'=>'Publishing package renewal','gateway_credits'=>'AI gateway credit top-up'}):($order->purpose==='credits'?'Sandbox AI credits':'Sandbox software licence '.$order->period)]]]],
   'success_url'=>$returnUrl.'?checkout=returned','cancel_url'=>$returnUrl.'?checkout=cancelled',
  ])->throw()->json();
  if(!is_array($session)||!str_starts_with((string)($session['id']??''),$live?'cs_live_':'cs_test_')||parse_url((string)($session['url']??''),PHP_URL_SCHEME)!=='https'||parse_url((string)$session['url'],PHP_URL_HOST)!=='checkout.stripe.com')throw new \RuntimeException('Unexpected checkout response.');
  abort_unless(BillingOrder::whereKey($order->id)->where('status','pending')->whereNull('stripe_session')->update(['stripe_session'=>$session['id']])===1,409);
  return $session['url'];
 }
 /** Resume an existing package checkout, never generate a second session blindly. */
 public function resumePackage(BillingOrder $order):?string{
  abort_unless($this->packageLiveEnabled()&&in_array($order->purpose,['publisher_package','publisher_renewal'],true)&&!$order->test_mode&&$order->status==='pending',409);
  $sid=$order->stripe_session;
  abort_unless(is_string($sid)&&strlen($sid)<=255&&preg_match('/^cs_live_[A-Za-z0-9_]+$/D',$sid),409,'Checkout session must be reconciled by support.');
  $s=Http::withToken(config('billing.stripe_secret'))->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false])->get('https://api.stripe.com/v1/checkout/sessions/'.$sid)->throw()->json();
  abort_unless(is_array($s)&&($s['id']??null)===$sid&&($s['client_reference_id']??null)===$order->reference&&($s['metadata']['order_reference']??null)===$order->reference&&($s['livemode']??null)===true&&($s['mode']??null)==='payment'&&($s['amount_total']??null)===$order->amount_minor&&($s['currency']??null)==='gbp',409);
  if(($s['status']??null)==='open'&&($s['payment_status']??null)==='unpaid'){
   $url=$s['url']??null;abort_unless(is_string($url)&&parse_url($url,PHP_URL_SCHEME)==='https'&&parse_url($url,PHP_URL_HOST)==='checkout.stripe.com',409);
   return $url;
  }
  $this->settle($order,$s,($s['status']??null)==='expired'?'checkout.session.expired':'checkout.session.completed',true);
  return null;
 }
 public function webhook(Request $r):void{
  $live=$this->gatewaySettlementEnabled();abort_unless($live||$this->enabled(),503);
  $raw=$r->getContent();abort_if(strlen($raw)>1048576,413);$header=(string)$r->header('Stripe-Signature');$timestamp=null;$signatures=[];
  foreach(explode(',',$header) as $part){[$k,$v]=array_pad(explode('=',trim($part),2),2,'');if($k==='t'&&ctype_digit($v))$timestamp=$v;if($k==='v1')$signatures[]=$v;}
  abort_unless($timestamp&&abs(time()-(int)$timestamp)<=300,400,'Invalid webhook timestamp.');
  $expected=hash_hmac('sha256',$timestamp.'.'.$raw,config('billing.webhook_secret'));
  abort_unless(collect($signatures)->contains(fn($sig)=>hash_equals($expected,$sig)),400,'Invalid webhook signature.');
  $event=json_decode($raw,true);abort_unless(is_array($event)&&($event['livemode']??null)===$live,400);
  if($live&&($event['type']??null)==='payment_intent.payment_failed'){
   $pi=$event['data']['object']??null;
   if(is_array($pi))$this->notifyFailedPayment($pi);
   return;
  }
  if($live&&in_array($event['type']??null,GatewayPaymentAdjustments::EVENTS,true)){
   $object=$event['data']['object']??null;abort_unless(is_array($object),400);app(GatewayPaymentAdjustments::class)->event($object);return;
  }
  if(!in_array($event['type']??null,['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.expired'],true))return;
  $s=$event['data']['object']??[];$ref=$s['client_reference_id']??null;
  if(!is_string($ref)||!Str::isUuid($ref)||($s['metadata']['order_reference']??null)!==$ref)return;
  $order=BillingOrder::where('reference',$ref)->first();if(!$order)return;
  $this->settle($order,$s,(string)$event['type'],$live);
 }
 public function reconcile(string $reference,string $sessionId):string{
  abort_unless($this->gatewaySettlementEnabled(),503);
  abort_unless(Str::isUuid($reference)&&strlen($sessionId)<=255&&preg_match('/^cs_live_[A-Za-z0-9_]+$/D',$sessionId),422);
  $order=BillingOrder::where('reference',$reference)->whereIn('purpose',['gateway_credits','publisher_package','publisher_renewal'])->where('test_mode',false)->firstOrFail();
  $s=Http::withToken(config('billing.stripe_secret'))->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false])->get('https://api.stripe.com/v1/checkout/sessions/'.$sessionId)->throw()->json();
  abort_unless(is_array($s)&&($s['id']??null)===$sessionId&&($s['client_reference_id']??null)===$reference&&($s['metadata']['order_reference']??null)===$reference&&($s['livemode']??null)===true&&($s['mode']??null)==='payment'&&($s['amount_total']??null)===$order->amount_minor&&($s['currency']??null)==='gbp',409,'Session does not match recorded order.');
  DB::transaction(function()use($order,$sessionId){
   Organisation::lockForUpdate()->findOrFail($order->organisation_id);
   $o=BillingOrder::lockForUpdate()->findOrFail($order->id);
   abort_if($o->stripe_session&&$o->stripe_session!==$sessionId,409);
   if(!$o->stripe_session&&$o->status==='pending')$o->update(['stripe_session'=>$sessionId]);
  });
  $this->settle($order,$s,($s['status']??null)==='expired'?'checkout.session.expired':'checkout.session.completed',true);
  return (string)$order->fresh()->status;
 }
 private function notifyFailedPayment(array $pi):void{
  $ref=$pi['metadata']['order_reference']??null;
  if(!is_string($ref)||!Str::isUuid($ref)||($pi['livemode']??null)!==true||!is_string($pi['id']??null)||!str_starts_with($pi['id'],'pi_'))return;
  $candidate=BillingOrder::where('reference',$ref)->where('test_mode',false)->whereIn('purpose',['gateway_credits','publisher_package','publisher_renewal'])->first();
  if(!$candidate)return;
  DB::transaction(function()use($candidate,$pi){
   Organisation::lockForUpdate()->findOrFail($candidate->organisation_id);
   $o=BillingOrder::lockForUpdate()->findOrFail($candidate->id);
   if($o->status!=='pending'||($pi['amount']??null)!==$o->amount_minor||($pi['currency']??null)!=='gbp')return;
   $customer=DB::table('customer_organisations')->where('organisation_id',$o->organisation_id)->value('customer_account_id');
   if(!$customer)return;
   $notices=app(\App\Commercial\CustomerNotices::class);
   $notices->queue((int)$customer,'payment-failed:'.$o->id,'Payment attempt unsuccessful','A payment attempt for billing order #'.$o->id.' did not succeed. Sign in to review the existing checkout. No service extension or credit was granted by this event.');
   $notices->operator((int)$customer,'payment-failed:'.$o->id,'Payment attempt unsuccessful','Billing order #'.$o->id.' remains pending. Review the existing checkout.');
   // A failed attempt is not a terminal Checkout session; never create another automatically.
  });
 }
 private function notifyOperator(BillingOrder $order,string $subject,string $body):void{
  $customer=DB::table('customer_organisations')->where('organisation_id',$order->organisation_id)->value('customer_account_id');
  if($customer)app(\App\Commercial\CustomerNotices::class)->operator((int)$customer,'payment:'.$order->id.':'.$order->status,$subject,$body.' Organisation #'.$order->organisation_id.'; '.$order->currency.' '.number_format($order->amount_minor/100,2).'. Billing order #'.$order->id.'.');
 }
 private function settle(BillingOrder $order,array $s,string $eventType,bool $live):void{
  DB::transaction(function()use($order,$s,$eventType,$live){
   Organisation::lockForUpdate()->findOrFail($order->organisation_id);
   $o=BillingOrder::lockForUpdate()->findOrFail($order->id);
   abort_unless($o->test_mode===!$live&&($live?in_array($o->purpose,['gateway_credits','publisher_package','publisher_renewal'],true):in_array($o->purpose,['credits','software'],true))&&$o->stripe_session&&$o->stripe_session===($s['id']??null),409,'Checkout not reconciled yet.');
   if($o->status==='paid'||$o->status==='review')return;
   if($eventType==='checkout.session.expired'){if($live)abort_unless(($s['status']??null)==='expired'&&($s['payment_status']??null)==='unpaid'&&($s['livemode']??null)===true&&($s['mode']??null)==='payment'&&($s['amount_total']??null)===$o->amount_minor&&($s['currency']??null)==='gbp',400);if($o->status==='pending'){$o->update(['status'=>'expired']);if($live)$this->notifyOperator($o,'Checkout expired','Payment was not completed.');}return;}
   if(($s['payment_status']??null)!=='paid')return;
   abort_unless(($s['mode']??null)==='payment'&&($s['livemode']??null)===$live&&($s['amount_total']??null)===$o->amount_minor&&strtoupper((string)($s['currency']??''))===$o->currency&&is_string($s['payment_intent']??null)&&str_starts_with($s['payment_intent'],'pi_'),400,'Payment does not match order.');
   if($o->status!=='pending'){$o->update(['status'=>'review','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);return;}
   if($live&&$o->purpose==='publisher_renewal'){
    abort_if(BillingOrder::where('stripe_payment',$s['payment_intent'])->where('id','!=',$o->id)->exists(),409);
    $o->update(['stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);
    app(\App\Commercial\PublisherRenewals::class)->settle($o);
    $o->update(['status'=>'paid']);
    $this->notifyOperator($o,'Publishing subscription renewed','Combined renewal payment verified.');
    return;
   }
   if($live&&$o->purpose==='publisher_package'){
    abort_if(BillingOrder::where('stripe_payment',$s['payment_intent'])->where('id','!=',$o->id)->exists(),409);
    $o->update(['stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);
    // Roll back provisioning activation atomically on any failure. The verified
    // payment remains available at Stripe for explicit reconciliation.
    app(\App\Commercial\SelfServicePublisher::class)->activate($o);
    $o->update(['status'=>'paid']);
    $this->notifyOperator($o,'New publishing subscription','First-term package payment verified; publisher activated.');
    return;
   }
   if($live){
    abort_unless($o->currency==='GBP'&&$o->credits===$o->amount_minor,409);
    // Payment was verified; credit remains owned by the organisation even if its licence expired meanwhile.
    abort_if(BillingOrder::where('stripe_payment',$s['payment_intent'])->where('id','!=',$o->id)->exists(),409,'Payment already assigned to another order.');
    app(GatewayWallet::class)->creditPayment($o->organisation_id,$o->amount_minor,$s['payment_intent']);
    $o->update(['status'=>'paid','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);
    $this->notifyOperator($o,'AI credit purchase','AI wallet top-up payment verified.');
    return;
   }
   $lic=Licence::where('organisation_id',$o->organisation_id)->with('plan')->lockForUpdate()->firstOrFail();
   if($o->purpose==='software'){
    if($lic->status!=='active'||$lic->kind!=='subscription'||$lic->plan_id!==$o->plan_id){$o->update(['status'=>'review','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);return;}
    if($o->period==='lifetime'&&IncludedAiAllowance::managed($lic->plan)){$o->update(['status'=>'review','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);return;}
    if($o->period==='lifetime')$lic->update(['kind'=>'lifetime','ends_at'=>null]);
    else{$start=$lic->ends_at&&$lic->ends_at->gt(now())?$lic->ends_at->copy():now();$lic->update(['ends_at'=>$o->period==='annual'?$start->addYearNoOverflow():$start->addMonthNoOverflow()]);}
   }else{
    if(!$lic->isActive()){$o->update(['status'=>'review','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);return;}
    AiCreditEntry::create(['organisation_id'=>$o->organisation_id,'units'=>$o->credits,'reference'=>'purchase:'.$o->reference,'reason'=>'sandbox_purchase','test_mode'=>true]);
   }
   $o->update(['status'=>'paid','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);
  },3);
 }
}
