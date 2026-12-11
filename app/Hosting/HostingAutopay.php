<?php
namespace App\Hosting;

use App\Commercial\{CustomerAccess,PackageAutopay,PackageRenewal};
use App\Models\CustomerAccount;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use RuntimeException;

/** Customer-authorised fixed-price recurring collection. No card data passes through this application. */
final class HostingAutopay{
 public function mode():?string{
  $mode=app(HostingPayments::class)->mode();
  if($mode==='test'&&config('hosting.autopay_test_enabled'))return 'test';
  if($mode==='live'&&config('hosting.autopay_live_enabled'))return 'live';
  return null;
 }
 private function api(){return Http::withToken(config('hosting.stripe_secret'))->asForm()->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false]);}
 private function validId(mixed $id,string $prefix):bool{return is_string($id)&&strlen($id)<=255&&preg_match('/^'.preg_quote($prefix,'/').'[A-Za-z0-9_]+$/D',$id)===1;}
 public function services(int $customer,string $kind){
  $a=app(CustomerAccess::class);
  if($kind==='shared')return DB::table('hosting_contracts')->whereIn('publisher_site_id',$a->sites($customer)->where('active',true)->whereNull('remote_server_id')->whereNotExists(fn($q)=>$q->selectRaw('1')->from('commercial_orders as co')->join('billing_orders as bo','bo.commercial_order_id','=','co.id')->whereColumn('co.provisioned_organisation_id','websites.organisation_id')->whereColumn('bo.organisation_id','websites.organisation_id')->where('bo.purpose','publisher_package')->where('bo.test_mode',false)->where('bo.status','paid'))->select('id'))->whereNotNull('next_bill_on')->where('monthly_price_pence','>',0);
  if($kind==='vps')return $a->allocations($customer)->where('kind','resale')->where('state','confirmed')->whereNotNull('next_bill_on')->where('monthly_price_pence','>',0);
  abort(404);
 }
 /** These helpers must run inside the caller's account/service update transaction. */
 public static function invalidateCustomer(int $customer):void{
  DB::table('hosting_autopay_mandates')->where('customer_account_id',$customer)->whereIn('state',['creating','awaiting','active'])->update(['state'=>'revoked','updated_at'=>now()]);
 }
 public static function invalidateService(string $kind,int $id):void{
  DB::table('hosting_autopay_mandates')->where('kind',$kind)->where('service_id',$id)->whereIn('state',['creating','awaiting','active'])->update(['state'=>'revoked','updated_at'=>now()]);
 }
 public function amount(object $service):int{return isset($service->combined_amount)?(int)$service->combined_amount:(int)$service->monthly_price_pence*($service->billing_interval==='annual'?12:1);}
 public function setup(int $customer,string $kind,int $serviceId,int $acceptedAmount,string $interval,string $firstPeriod,string $returnUrl):string{
  $mode=$this->mode();if(!$mode)throw new RuntimeException('Automatic collection is disabled.');
  $test=$mode==='test';
  $m=DB::transaction(function()use($customer,$kind,$serviceId,$acceptedAmount,$interval,$firstPeriod,$test){
   $account=CustomerAccount::lockForUpdate()->findOrFail($customer);
   if(!$account->active||!\App\Commercial\CustomerSecurity::verified($account)||$account->setup_hash!==null)throw new RuntimeException('Account inactive.');
   $service=$kind==='package'?app(PackageAutopay::class)->service($customer,$serviceId,true):$this->services($customer,$kind)->where('id',$serviceId)->lockForUpdate()->first();
   if(!$service||$this->amount($service)!==$acceptedAmount||$service->billing_interval!==$interval||$acceptedAmount<30||$service->next_bill_on!==$firstPeriod||$service->next_bill_on<=now('UTC')->toDateString())throw new RuntimeException('Billing terms changed or no future billing period. Refresh and review.');
   if(DB::table('hosting_autopay_mandates')->where('kind',$kind)->where('service_id',$serviceId)->where('test_mode',$test)->whereIn('state',['creating','awaiting','active'])->exists())throw new RuntimeException('An authorisation already exists. Finish or revoke it first.');
   $id=DB::table('hosting_autopay_mandates')->insertGetId(['customer_account_id'=>$customer,'kind'=>$kind,'service_id'=>$serviceId,'reference'=>(string)Str::uuid(),'test_mode'=>$test,'amount_pence'=>$acceptedAmount,'interval'=>$interval,'first_period'=>$service->next_bill_on,'state'=>'creating','consented_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
   return DB::table('hosting_autopay_mandates')->where('id',$id)->first();
  });
  try{
   $c=$this->api()->withHeaders(['Idempotency-Key'=>'hosting-customer-'.$m->reference])->post('https://api.stripe.com/v1/customers',['metadata'=>['hosting_mandate'=>$m->reference]])->throw()->json();
   if(!$this->validId($c['id']??null,'cus_')||($c['livemode']??null)!==!$test)throw new RuntimeException('Unexpected customer response.');
   DB::table('hosting_autopay_mandates')->where('id',$m->id)->update(['stripe_customer'=>$c['id'],'updated_at'=>now()]);
   $s=$this->api()->withHeaders(['Idempotency-Key'=>'hosting-setup-'.$m->reference])->post('https://api.stripe.com/v1/checkout/sessions',[
    'mode'=>'setup','currency'=>'gbp','customer'=>$c['id'],'payment_method_types'=>['card'],'client_reference_id'=>$m->reference,'metadata'=>['hosting_mandate'=>$m->reference],'setup_intent_data'=>['metadata'=>['hosting_mandate'=>$m->reference]],'success_url'=>$returnUrl,'cancel_url'=>$returnUrl
   ])->throw()->json();
   if(!$this->validId($s['id']??null,$test?'cs_test_':'cs_live_')||parse_url((string)($s['url']??''),PHP_URL_SCHEME)!=='https'||parse_url((string)$s['url'],PHP_URL_HOST)!=='checkout.stripe.com')throw new RuntimeException('Unexpected setup response.');
   $updated=DB::table('hosting_autopay_mandates')->where('id',$m->id)->where('state','creating')->update(['stripe_session'=>$s['id'],'state'=>'awaiting','updated_at'=>now()]);
   if($updated!==1)throw new RuntimeException('Authorisation was revoked.');
   return $s['url'];
  }catch(\Throwable){throw new RuntimeException('Setup could not be confirmed. No automatic collection is active. Revoke the incomplete authorisation or contact support.');}
 }
 public function finish(int $customer,int $id):void{
  $mode=$this->mode();if(!$mode)throw new RuntimeException('Automatic collection disabled.');
  $test=$mode==='test';$m=DB::table('hosting_autopay_mandates')->where('id',$id)->where('customer_account_id',$customer)->where('test_mode',$test)->where('state','awaiting')->first();
  if(!$m||!$this->validId($m->stripe_session,$test?'cs_test_':'cs_live_'))throw new RuntimeException('No matching pending setup.');
  $s=$this->api()->get('https://api.stripe.com/v1/checkout/sessions/'.$m->stripe_session)->throw()->json();
  if(($s['id']??null)!==$m->stripe_session||($s['status']??null)!=='complete'||($s['mode']??null)!=='setup'||($s['livemode']??null)!==!$test||($s['customer']??null)!==$m->stripe_customer||($s['metadata']['hosting_mandate']??null)!==$m->reference||($s['client_reference_id']??null)!==$m->reference||!$this->validId($s['setup_intent']??null,'seti_'))throw new RuntimeException('Setup has not been completed or does not match.');
  $i=$this->api()->get('https://api.stripe.com/v1/setup_intents/'.$s['setup_intent'])->throw()->json();
  if(($i['id']??null)!==$s['setup_intent']||($i['status']??null)!=='succeeded'||($i['usage']??null)!=='off_session'||($i['livemode']??null)!==!$test||($i['customer']??null)!==$m->stripe_customer||($i['metadata']['hosting_mandate']??null)!==$m->reference||!$this->validId($i['payment_method']??null,'pm_'))throw new RuntimeException('Card authorisation could not be verified.');
  DB::transaction(function()use($m,$i,$customer){
   $account=CustomerAccount::lockForUpdate()->findOrFail($customer);
   $service=$m->kind==='package'?app(PackageAutopay::class)->service($customer,(int)$m->service_id,true):$this->services($customer,$m->kind)->where('id',$m->service_id)->lockForUpdate()->first();
   if(!$account->active||$account->setup_hash!==null||!$service||$service->billing_interval!==$m->interval||$this->amount($service)!==(int)$m->amount_pence||$service->next_bill_on!==$m->first_period||$m->first_period<=now('UTC')->toDateString())throw new RuntimeException('Billing terms changed. Revoke this setup and review the new terms.');
   if(DB::table('hosting_autopay_mandates')->where('id',$m->id)->where('state','awaiting')->update(['state'=>'active','stripe_method'=>$i['payment_method'],'updated_at'=>now()])!==1)throw new RuntimeException('Setup was revoked.');
  });
 }
 public function revoke(int $customer,int $id):void{
  DB::transaction(function()use($customer,$id){
   CustomerAccount::lockForUpdate()->findOrFail($customer);
   abort_unless(DB::table('hosting_autopay_mandates')->where('id',$id)->where('customer_account_id',$customer)->exists(),404);
   DB::table('hosting_autopay_mandates')->where('id',$id)->where('customer_account_id',$customer)->whereIn('state',['creating','awaiting','active'])->update(['state'=>'revoked','updated_at'=>now()]);
  });
 }
 /** One attempt for each statement and mode, never automatically retry an ambiguous or declined payment. */
 public function collect(int $limit=30):int{
  $mode=$this->mode();if(!$mode)return 0;$test=$mode==='test';$count=0;
  $mandates=DB::table('hosting_autopay_mandates')->where('state','active')->where('test_mode',$test)->orderBy('id')->lazyById(100);
  foreach($mandates as $m){
   if($count>=max(1,min(100,$limit)))break;
   if($m->kind==='package'){
    try{if(app(PackageAutopay::class)->submit($m))$count++;}catch(\Throwable){\Illuminate\Support\Facades\Log::warning('Package collection deferred',['mandate_id'=>$m->id]);}
    continue;
   }
   $table=HostingPayments::table($m->kind);$field=$m->kind==='shared'?'hosting_contract_id':'hosting_allocation_id';
   // Only current/future agreed periods, never catch up old arrears without another authorisation.
   $invoice=DB::table($table)->where($field,$m->service_id)->where('state','open')->where('period_start','>=',$m->first_period)->where('period_start',now('UTC')->toDateString())->where('amount_pence',$m->amount_pence)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('hosting_payment_attempts')->whereColumn('hosting_payment_attempts.invoice_id',$table.'.id')->where('kind',$m->kind)->where('test_mode',$test))->orderBy('id')->first();
   if(!$invoice)continue;
   $attempt=DB::transaction(function()use($m,$table,$invoice,$test){
    $account=CustomerAccount::lockForUpdate()->find($m->customer_account_id);
    $service=$this->services($m->customer_account_id,$m->kind)->where('id',$m->service_id)->lockForUpdate()->first();
    $mandate=DB::table('hosting_autopay_mandates')->where('id',$m->id)->lockForUpdate()->first();
    $i=DB::table($table)->where('id',$invoice->id)->lockForUpdate()->first();
    if(!$account||!$account->active||$account->setup_hash!==null||!$service||!$mandate||$mandate->state!=='active'||$service->billing_interval!==$mandate->interval||$this->amount($service)!==(int)$mandate->amount_pence||!$i||$i->state!=='open'||(int)$i->amount_pence!==(int)$mandate->amount_pence||$i->period_start!==now('UTC')->toDateString()||$i->period_start<$mandate->first_period||!$this->validId($mandate->stripe_customer,'cus_')||!$this->validId($mandate->stripe_method,'pm_'))return null;
    $start=\Carbon\CarbonImmutable::parse($i->period_start,'UTC');
    $end=$mandate->interval==='annual'?$start->addYearNoOverflow():$start->addMonthNoOverflow();
    if($i->period_end!==$end->toDateString())return null;
    if(DB::table('hosting_payment_attempts')->where('kind',$m->kind)->where('invoice_id',$i->id)->where('test_mode',$test)->exists())return null;
    $id=DB::table('hosting_payment_attempts')->insertGetId(['reference'=>(string)Str::uuid(),'kind'=>$m->kind,'invoice_id'=>$i->id,'amount_pence'=>$i->amount_pence,'test_mode'=>$test,'method'=>'autopay','hosting_autopay_mandate_id'=>$m->id,'state'=>'submitted','created_at'=>now(),'updated_at'=>now()]);
    return DB::table('hosting_payment_attempts')->where('id',$id)->first();
   });
   if(!$attempt)continue;$count++;
   try{
    $pi=$this->api()->withHeaders(['Idempotency-Key'=>'hosting-autopay-'.$attempt->reference])->post('https://api.stripe.com/v1/payment_intents',[
     'amount'=>(int)$attempt->amount_pence,'currency'=>'gbp','customer'=>$m->stripe_customer,'payment_method'=>$m->stripe_method,'payment_method_types'=>['card'],'off_session'=>'true','confirm'=>'true','metadata'=>['hosting_autopay'=>$attempt->reference]
    ])->json();
    $intent=$pi['error']['payment_intent']??$pi;
    if(is_array($intent)&&$this->validId($intent['id']??null,'pi_'))$this->settle($attempt,$m,$intent,$test);
   }catch(\Throwable){\Illuminate\Support\Facades\Log::warning('Hosting autopay needs reconciliation',['attempt_id'=>$attempt->id]);}
  }
  return $count;
 }
 private function settle(object $a,object $m,array $pi,bool $test):void{
  if(!$this->validId($pi['id']??null,'pi_')||($pi['livemode']??null)!==!$test||($pi['metadata']['hosting_autopay']??null)!==$a->reference||($pi['customer']??null)!==$m->stripe_customer||($pi['payment_method']??null)!==$m->stripe_method||($pi['amount']??null)!==(int)$a->amount_pence||($pi['currency']??null)!=='gbp')throw new RuntimeException('Payment intent does not match authorisation.');
  DB::transaction(function()use($a,$pi,$test){
   $table=HostingPayments::table($a->kind);$i=DB::table($table)->where('id',$a->invoice_id)->lockForUpdate()->first();$attempt=DB::table('hosting_payment_attempts')->where('id',$a->id)->lockForUpdate()->first();
   if(!$attempt||!$i||$attempt->method!=='autopay'||($attempt->stripe_payment&&$attempt->stripe_payment!==$pi['id']))throw new RuntimeException('Payment attempt changed.');
   if(in_array($attempt->state,['paid','test_paid','cancelled'],true))return;
   $state=($pi['status']??null)==='canceled'?'cancelled':'review';
   if(($pi['status']??null)==='succeeded'&&($pi['amount_received']??null)===(int)$attempt->amount_pence&&$i->state==='open'&&(int)$i->amount_pence===(int)$attempt->amount_pence)$state=$test?'test_paid':'paid';
   if($state==='paid')DB::table($table)->where('id',$i->id)->update(['state'=>'paid','payment_reference'=>$pi['id'],'paid_at'=>now(),'updated_at'=>now()]);
   DB::table('hosting_payment_attempts')->where('id',$a->id)->update(['state'=>$state,'stripe_payment'=>$pi['id'],'updated_at'=>now()]);
  },3);
 }
 public function reconcile(int $id,?string $intentId=null):string{
  $mode=app(HostingPayments::class)->mode();if(!$mode)throw new RuntimeException('Stripe mode is disabled.');$test=$mode==='test';
  $a=DB::table('hosting_payment_attempts')->where('id',$id)->where('method','autopay')->where('test_mode',$test)->first();
  if(!$a)throw new RuntimeException('Unknown payment attempt.');
  $intent=$a->stripe_payment??$intentId;if(!$this->validId($intent,'pi_')||($intentId&&$intentId!==$intent))throw new RuntimeException('Require exact payment intent.');
  $m=DB::table('hosting_autopay_mandates')->where('id',$a->hosting_autopay_mandate_id)->first();
  $pi=$this->api()->get('https://api.stripe.com/v1/payment_intents/'.$intent)->throw()->json();
  if(!$m||($pi['id']??null)!==$intent)throw new RuntimeException('Unknown mandate or payment.');
  $this->settle($a,$m,$pi,$test);
  return (string)DB::table('hosting_payment_attempts')->where('id',$id)->value('state');
 }
}
