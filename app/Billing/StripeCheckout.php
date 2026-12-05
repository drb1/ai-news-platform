<?php
namespace App\Billing;
use App\Models\{BillingOrder,Organisation,Licence,AiCreditEntry,PlanPrice};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
class StripeCheckout {
 public function live():bool{return !config('remote.mode')&&app()->environment('production')&&config('lnn.deployment_role')==='production'&&config('billing.live_enabled')&&str_starts_with((string)config('billing.stripe_secret'),'sk_live_')&&str_starts_with((string)config('billing.webhook_secret'),'whsec_');}
 public function enabled():bool{
  return $this->live()||(!config('remote.mode')&&app()->environment('local','testing')&&config('billing.test_enabled')&&str_starts_with((string)config('billing.stripe_secret'),'sk_test_')&&str_starts_with((string)config('billing.webhook_secret'),'whsec_'));
 }
 public function order(int $org,int $user,string $purpose,string $selection):BillingOrder{
  abort_unless($this->enabled(),503,'Stripe billing is not configured.');
  return DB::transaction(function()use($org,$user,$purpose,$selection){
   Organisation::lockForUpdate()->findOrFail($org);
   $lic=Licence::where('organisation_id',$org)->with('plan')->lockForUpdate()->firstOrFail();
   if($lic->status!=='active')throw ValidationException::withMessages(['purchase'=>'Contact support about your licence.']);
   $data=['organisation_id'=>$org,'user_id'=>$user,'reference'=>(string)Str::uuid(),'purpose'=>$purpose,'test_mode'=>!$this->live()];
   if($purpose==='gateway_credit'){
    abort_unless($this->live()&&$lic->isActive()&&$lic->ai_mode==='gateway',403);
    $bundle=config('billing.gateway_bundles.'.$selection);abort_unless(is_array($bundle)&&isset($bundle['amount_minor'])&&(int)$bundle['amount_minor']>0,422);
    $data+=['currency'=>'GBP','amount_minor'=>(int)$bundle['amount_minor']];
   }elseif($purpose==='credits'){
    abort_if($this->live(),403,'Sandbox credits are not sold for real money.');
    if(!in_array($selection,array_keys(config('billing.bundles')),true))throw ValidationException::withMessages(['purchase'=>'Unknown credit bundle.']);
    if(!$lic->isActive())throw ValidationException::withMessages(['purchase'=>'An active software licence is required.']);
    $bundle=config('billing.bundles.'.$selection);
    if(!is_array($bundle))throw ValidationException::withMessages(['purchase'=>'Unknown credit bundle.']);
    $data+=$bundle;
   }else{
    abort_unless(in_array($purpose,['software','software_recurring'],true),422);
    $price=PlanPrice::where('plan_id',$lic->plan_id)->where('currency','GBP')->where('amount_minor','>',0)->findOrFail((int)$selection);
    if(!$lic->plan->active||$lic->kind!=='subscription'||!in_array($price->period,['monthly','annual','lifetime'],true))throw ValidationException::withMessages(['purchase'=>'Only same-plan subscription renewal or lifetime conversion is available.']);
    if($purpose==='software_recurring')abort_unless($this->live()&&config('billing.recurring_enabled')&&in_array($price->period,['monthly','annual'],true)&&(!$lic->ends_at||$lic->ends_at->lte(now())),422,'Start recurring billing after the existing prepaid term expires.');
    abort_if(BillingOrder::where('organisation_id',$org)->where('purpose','software_recurring')->where('test_mode',false)->whereIn('status',['pending','paid','review'])->exists(),409,'An existing recurring subscription requires reconciliation or cancellation first.');
    // One outstanding software order at a time. Operator reconciliation is required for abandoned orders.
    if(BillingOrder::where('organisation_id',$org)->whereIn('purpose',['software','software_recurring'])->where('test_mode',!$this->live())->whereIn('status',['pending','review'])->exists())throw ValidationException::withMessages(['purchase'=>'A software order is outstanding. Complete it or contact support.']);
    $data+=['plan_id'=>$lic->plan_id,'period'=>$price->period,'currency'=>$price->currency,'amount_minor'=>$price->amount_minor];
   }
   return BillingOrder::create($data);
  },3);
 }
 public function session(BillingOrder $order,string $returnUrl):string {
  abort_unless($this->enabled(),503);
  abort_unless($order->test_mode===!$this->live(),403);
  $recurring=$order->purpose==='software_recurring';
  $price=['currency'=>strtolower($order->currency),'unit_amount'=>$order->amount_minor,'product_data'=>['name'=>match($order->purpose){'credits'=>'Sandbox AI credits','gateway_credit'=>'Prepaid GBP AI balance',default=>($order->test_mode?'Sandbox ':'').'Software licence '.$order->period}]];
  if($recurring)$price['recurring']=['interval'=>$order->period==='annual'?'year':'month'];
  $data=[
   'mode'=>$recurring?'subscription':'payment','payment_method_types'=>['card'],
   'client_reference_id'=>$order->reference,'metadata'=>['order_reference'=>$order->reference],
   'line_items'=>[['quantity'=>1,'price_data'=>$price]],
   'success_url'=>$returnUrl.'?checkout=returned','cancel_url'=>$returnUrl.'?checkout=cancelled',
  ];if($recurring)$data['subscription_data']=['metadata'=>['order_reference'=>$order->reference]];
  $session=Http::withToken(config('billing.stripe_secret'))->withHeaders(['Idempotency-Key'=>'news-'.$order->reference,'Stripe-Version'=>'2024-06-20'])->withOptions(['allow_redirects'=>false])->asForm()->connectTimeout(10)->timeout(25)->post('https://api.stripe.com/v1/checkout/sessions',$data)->throw()->json();
  if(!is_array($session)||!str_starts_with((string)($session['id']??''),$order->test_mode?'cs_test_':'cs_live_')||parse_url((string)($session['url']??''),PHP_URL_SCHEME)!=='https'||parse_url((string)$session['url'],PHP_URL_HOST)!=='checkout.stripe.com')throw new \RuntimeException('Unexpected checkout response.');
  $order->update(['stripe_session'=>$session['id']]);
  return $session['url'];
 }
 public function webhook(Request $r):void{
  abort_unless($this->enabled(),503);
  $raw=$r->getContent();$header=(string)$r->header('Stripe-Signature');$timestamp=null;$signatures=[];
  foreach(explode(',',$header) as $part){[$k,$v]=array_pad(explode('=',trim($part),2),2,'');if($k==='t'&&ctype_digit($v))$timestamp=$v;if($k==='v1')$signatures[]=$v;}
  abort_unless($timestamp&&abs(time()-(int)$timestamp)<=300,400,'Invalid webhook timestamp.');
  $expected=hash_hmac('sha256',$timestamp.'.'.$raw,config('billing.webhook_secret'));
  abort_unless(collect($signatures)->contains(fn($sig)=>hash_equals($expected,$sig)),400,'Invalid webhook signature.');
  $event=json_decode($raw,true);abort_unless(is_array($event)&&($event['livemode']??null)===$this->live(),400);
  if($this->live()&&($event['type']??null)==='invoice.paid'){app(RecurringSoftware::class)->invoice((string)($event['data']['object']['id']??''));return;}
  if($this->live()&&($event['type']??null)==='customer.subscription.deleted'){app(RecurringSoftware::class)->deleted((string)($event['data']['object']['id']??''));return;}
  if(!in_array($event['type']??null,['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.expired'],true))return;
  $s=$event['data']['object']??[];$ref=$s['client_reference_id']??null;
  if(!is_string($ref)||!Str::isUuid($ref)||($s['metadata']['order_reference']??null)!==$ref)return;
  $order=BillingOrder::where('reference',$ref)->first();if(!$order)return;
  DB::transaction(function()use($order,$s,$event){
   Organisation::lockForUpdate()->findOrFail($order->organisation_id);
   $o=BillingOrder::lockForUpdate()->findOrFail($order->id);
   abort_unless($o->test_mode===!$this->live()&&$o->stripe_session&&$o->stripe_session===($s['id']??null),409,'Checkout not reconciled yet.');
   if($o->status==='paid'||$o->status==='review')return;
   if($event['type']==='checkout.session.expired'){if($o->status==='pending')$o->update(['status'=>'expired']);return;}
   if($o->purpose==='software_recurring')return; // Only a reconciled paid invoice grants time.
   if(($s['payment_status']??null)!=='paid')return;
   abort_unless(($s['mode']??null)==='payment'&&($s['livemode']??null)===!$o->test_mode&&($s['amount_total']??null)===$o->amount_minor&&strtoupper((string)($s['currency']??''))===$o->currency&&is_string($s['payment_intent']??null)&&str_starts_with($s['payment_intent'],'pi_'),400,'Payment does not match order.');
   if($o->status!=='pending'){$o->update(['status'=>'review','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);return;}
   $lic=Licence::where('organisation_id',$o->organisation_id)->lockForUpdate()->firstOrFail();
   if($o->purpose==='software'){
    if($lic->status!=='active'||$lic->kind!=='subscription'||$lic->plan_id!==$o->plan_id){$o->update(['status'=>'review','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);return;}
    if($o->period==='lifetime')$lic->update(['kind'=>'lifetime','ends_at'=>null]);
    else{$start=$lic->ends_at&&$lic->ends_at->gt(now())?$lic->ends_at->copy():now();$lic->update(['ends_at'=>$o->period==='annual'?$start->addYearNoOverflow():$start->addMonthNoOverflow()]);}
   }elseif($o->purpose==='gateway_credit'){
    if($o->test_mode||!$lic->isActive()||$lic->ai_mode!=='gateway'){$o->update(['status'=>'review','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);return;}
    DB::table('gateway_credit_entries')->insert(['organisation_id'=>$o->organisation_id,'amount_minor'=>$o->amount_minor,'reference'=>'stripe:'.$o->reference,'reason'=>'Verified live AI top-up','created_at'=>now(),'updated_at'=>now()]);
   }else{
    abort_unless($o->test_mode&&$o->purpose==='credits',409);
    if(!$lic->isActive()){$o->update(['status'=>'review','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);return;}
    AiCreditEntry::create(['organisation_id'=>$o->organisation_id,'units'=>$o->credits,'reference'=>'purchase:'.$o->reference,'reason'=>'sandbox_purchase','test_mode'=>true]);
   }
   $o->update(['status'=>'paid','stripe_payment'=>$s['payment_intent'],'paid_at'=>now()]);
  },3);
 }
}
