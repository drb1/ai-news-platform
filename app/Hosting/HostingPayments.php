<?php
namespace App\Hosting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use RuntimeException;

final class HostingPayments{
 public function mode():?string{
  if(config('remote.mode'))return null;
  $key=(string)config('hosting.stripe_secret');$hook=(string)config('hosting.stripe_webhook_secret');
  if(!str_starts_with($hook,'whsec_'))return null;
  if(!config('hosting.stripe_live_enabled')&&config('hosting.stripe_test_enabled')&&(app()->environment('local','testing')||config('lnn.deployment_role')==='staging')&&str_starts_with($key,'sk_test_'))return 'test';
  if(config('hosting.stripe_live_enabled')&&app()->environment('production')&&config('lnn.deployment_role')==='production'&&str_starts_with($key,'sk_live_'))return 'live';
  return null;
 }
 public static function table(string $kind):string{return match($kind){'shared'=>'hosting_invoices','vps'=>'hosting_vps_invoices',default=>throw new RuntimeException('Invalid statement kind.')};}
 public static function assertManualAllowed(string $kind,int $id):void{
  if(DB::table('hosting_payment_attempts')->where('kind',$kind)->where('invoice_id',$id)->where('test_mode',false)->whereIn('state',['submitted','pending','review'])->exists())throw new RuntimeException('Live checkout requires payment reconciliation before manual settlement.');
 }
 public function checkout(string $kind,int $id,string $returnUrl,?int $customerId=null,?int $sessionVersion=null):string{
  $mode=$this->mode();if(!$mode)throw new RuntimeException('Hosting checkout is disabled.');
  $test=$mode==='test';$table=self::table($kind);
  $attempt=DB::transaction(function()use($kind,$id,$test,$table,$customerId,$sessionVersion){
   if($customerId!==null){
    $account=\App\Models\CustomerAccount::lockForUpdate()->find($customerId);
    abort_unless($account&&$account->active&&\App\Commercial\CustomerSecurity::verified($account)&&$account->setup_hash===null&&$account->session_version===$sessionVersion,403);
    abort_unless(app(\App\Commercial\CustomerAccess::class)->invoices($customerId,$kind)->where('id',$id)->exists(),404);
   }
   $invoice=DB::table($table)->where('id',$id)->lockForUpdate()->first();
   if(!$invoice||$invoice->state!=='open'||$invoice->amount_pence<30)throw new RuntimeException('Require an open statement of at least £0.30.');
   if(DB::table('hosting_payment_attempts')->where('kind',$kind)->where('invoice_id',$id)->where('test_mode',$test)->whereNotIn('state',['expired','cancelled'])->exists())throw new RuntimeException('Checkout already attempted; reconcile with Stripe before making another payment link.');
   $reference=(string)Str::uuid();$key=DB::table('hosting_payment_attempts')->insertGetId(['reference'=>$reference,'kind'=>$kind,'invoice_id'=>$id,'amount_pence'=>$invoice->amount_pence,'test_mode'=>$test,'state'=>'submitted','created_at'=>now(),'updated_at'=>now()]);
   return DB::table('hosting_payment_attempts')->where('id',$key)->first();
  });
  try{
   $s=Http::withToken(config('hosting.stripe_secret'))->withHeaders(['Idempotency-Key'=>'hosting-'.$attempt->reference])->asForm()->connectTimeout(5)->timeout(25)->withOptions(['allow_redirects'=>false])->post('https://api.stripe.com/v1/checkout/sessions',[
    'mode'=>'payment','payment_method_types'=>['card'],'adaptive_pricing'=>['enabled'=>'false'],'client_reference_id'=>$attempt->reference,
    'metadata'=>['hosting_reference'=>$attempt->reference],'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'gbp','unit_amount'=>(int)$attempt->amount_pence,'product_data'=>['name'=>($test?'TEST ':'').'Hosting statement #'.$id]]]],
    'success_url'=>$returnUrl,'cancel_url'=>$returnUrl,
   ])->throw()->json();
   if(!is_array($s)||!str_starts_with((string)($s['id']??''),$test?'cs_test_':'cs_live_')||parse_url((string)($s['url']??''),PHP_URL_SCHEME)!=='https'||parse_url((string)$s['url'],PHP_URL_HOST)!=='checkout.stripe.com')throw new RuntimeException('Unexpected Stripe response.');
   // Reconciliation may have already resolved a slow API response. Never overwrite a terminal state.
   $updated=DB::table('hosting_payment_attempts')->where('id',$attempt->id)->where('state','submitted')->whereNull('stripe_session')->update(['stripe_session'=>$s['id'],'state'=>'pending','updated_at'=>now()]);
   if($updated!==1)throw new RuntimeException('Checkout attempt changed; reconcile before continuing.');
   return $s['url'];
  }catch(\Throwable){throw new RuntimeException('Checkout outcome uncertain; request retained. Reconcile in Stripe. Do not retry or collect manually.');}
 }
 public function webhook(Request $r):void{
  $mode=$this->mode();abort_unless($mode,503);$test=$mode==='test';$raw=$r->getContent();abort_if(strlen($raw)>1048576,413);
  $t=null;$sigs=[];foreach(explode(',',(string)$r->header('Stripe-Signature')) as $part){[$k,$v]=array_pad(explode('=',trim($part),2),2,'');if($k==='t'&&ctype_digit($v))$t=$v;if($k==='v1')$sigs[]=$v;}
  abort_unless($t&&abs(time()-(int)$t)<=300&&collect($sigs)->contains(fn($sig)=>hash_equals(hash_hmac('sha256',$t.'.'.$raw,config('hosting.stripe_webhook_secret')),$sig)),400);
  $event=json_decode($raw,true);abort_unless(is_array($event)&&($event['livemode']??null)===!$test,400);
  if(!in_array($event['type']??null,['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.expired'],true))return;
  $s=$event['data']['object']??[];$ref=$s['metadata']['hosting_reference']??null;
  if(!is_string($ref)||!Str::isUuid($ref)||($s['client_reference_id']??null)!==$ref)return;
  $this->settle($s,$test,(string)$event['type']);
 }
 /** Fetch the exact checkout session directly from the authenticated Stripe API.
  * Can recover a submitted attempt when a verified session ID is supplied by the operator.
  */
 public function reconcile(int $attemptId,?string $sessionId=null):string{
  $mode=$this->mode();if(!$mode)throw new RuntimeException('Hosting checkout is disabled.');
  $test=$mode==='test';$a=DB::table('hosting_payment_attempts')->where('id',$attemptId)->where('method','checkout')->where('test_mode',$test)->first();
  if(!$a)throw new RuntimeException('Payment attempt not found in the current mode.');
  $sid=$a->stripe_session??$sessionId;
  if(!is_string($sid)||!preg_match($test?'/^cs_test_[A-Za-z0-9_]+$/D':'/^cs_live_[A-Za-z0-9_]+$/D',$sid)||strlen($sid)>255||($sessionId&&$sessionId!==$sid))throw new RuntimeException('Require the exact Stripe Checkout session ID.');
  $s=Http::withToken(config('hosting.stripe_secret'))->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false])->get('https://api.stripe.com/v1/checkout/sessions/'.$sid)->throw()->json();
  if(!is_array($s)||($s['id']??null)!==$sid||($s['livemode']??null)!==!$test||($s['mode']??null)!=='payment'||($s['client_reference_id']??null)!==$a->reference||($s['metadata']['hosting_reference']??null)!==$a->reference||($s['amount_total']??null)!==(int)$a->amount_pence||($s['currency']??null)!=='gbp')throw new RuntimeException('Stripe session does not match the recorded attempt.');
  DB::transaction(function()use($a,$sid){
   $table=self::table($a->kind);DB::table($table)->where('id',$a->invoice_id)->lockForUpdate()->first();
   $locked=DB::table('hosting_payment_attempts')->where('id',$a->id)->lockForUpdate()->first();
   if($locked->stripe_session&&$locked->stripe_session!==$sid)throw new RuntimeException('Session changed.');
   if($locked->state==='submitted')DB::table('hosting_payment_attempts')->where('id',$a->id)->update(['stripe_session'=>$sid,'state'=>'pending','updated_at'=>now()]);
  });
  $this->settle($s,$test,($s['status']??null)==='expired'?'checkout.session.expired':'checkout.session.completed');
  return (string)DB::table('hosting_payment_attempts')->where('id',$attemptId)->value('state');
 }
 private function settle(array $s,bool $test,string $eventType):void{
  $ref=$s['metadata']['hosting_reference']??null;if(!is_string($ref)||!Str::isUuid($ref)||($s['client_reference_id']??null)!==$ref)return;
  $a=DB::table('hosting_payment_attempts')->where('reference',$ref)->first();if(!$a)return;
  DB::transaction(function()use($a,$s,$test,$eventType){
   $table=self::table($a->kind);$invoice=DB::table($table)->where('id',$a->invoice_id)->lockForUpdate()->first();$attempt=DB::table('hosting_payment_attempts')->where('id',$a->id)->lockForUpdate()->first();
   abort_unless($invoice&&$attempt&&$attempt->method==='checkout'&&(bool)$attempt->test_mode===$test&&$attempt->stripe_session&&$attempt->stripe_session===($s['id']??null),409);
   if(in_array($attempt->state,['paid','test_paid','review'],true))return;
   if($eventType==='checkout.session.expired'){abort_unless(($s['status']??null)==='expired'&&($s['payment_status']??null)==='unpaid'&&($s['mode']??null)==='payment'&&($s['livemode']??null)===!$test&&($s['currency']??null)==='gbp'&&($s['amount_total']??null)===(int)$attempt->amount_pence,400);if($attempt->state==='pending')DB::table('hosting_payment_attempts')->where('id',$a->id)->update(['state'=>'expired','updated_at'=>now()]);return;}
   if(($s['payment_status']??null)!=='paid')return;
   abort_unless(($s['mode']??null)==='payment'&&($s['livemode']??null)===!$test&&($s['amount_total']??null)===(int)$attempt->amount_pence&&($s['currency']??null)==='gbp'&&is_string($s['payment_intent']??null)&&str_starts_with($s['payment_intent'],'pi_'),400);
   $state=$test?'test_paid':'paid';
   if($attempt->state!=='pending'||$invoice->state!=='open'||(int)$invoice->amount_pence!==(int)$attempt->amount_pence)$state='review';
   if($state==='paid')DB::table($table)->where('id',$invoice->id)->update(['state'=>'paid','payment_reference'=>$s['payment_intent'],'paid_at'=>now(),'updated_at'=>now()]);
   DB::table('hosting_payment_attempts')->where('id',$a->id)->update(['state'=>$state,'stripe_payment'=>$s['payment_intent'],'updated_at'=>now()]);
  },3);
 }
}
