<?php
namespace App\Billing;
use App\Models\{BillingOrder,Organisation};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;

/** Reconcile against current Stripe state, never infer a refund from a browser redirect. */
final class GatewayPaymentAdjustments{
 public const EVENTS=['refund.created','refund.updated','refund.failed','charge.refunded','charge.dispute.created','charge.dispute.updated','charge.dispute.closed','charge.dispute.funds_withdrawn','charge.dispute.funds_reinstated'];
 private function get(string $path,array $params=[]):array{
  $r=Http::withToken(config('billing.stripe_secret'))->withOptions(['allow_redirects'=>false])->connectTimeout(5)->timeout(15)->get('https://api.stripe.com/v1/'.$path,$params)->throw()->json();
  abort_unless(is_array($r),502);return $r;
 }
 public static function target(int $original,array $refunds,array $disputes):int{
  $sum=0;$seen=[];
  foreach($refunds as $r){
   abort_unless(is_string($r['id']??null)&&!isset($seen[$r['id']])&&is_int($r['amount']??null)&&$r['amount']>0&&$r['amount']<=$original&&($r['currency']??null)==='gbp',409);
   $seen[$r['id']]=true;
   if(in_array($r['status']??null,['succeeded','pending','requires_action'],true))$sum+=$r['amount'];
   else abort_unless(in_array($r['status']??null,['failed','canceled'],true),409);
  }
  foreach($disputes as $d){
   abort_unless(is_string($d['id']??null)&&!isset($seen[$d['id']])&&is_int($d['amount']??null)&&$d['amount']>0&&$d['amount']<=$original&&($d['currency']??null)==='gbp',409);
   $seen[$d['id']]=true;
   // Conservative hold while a dispute is unresolved; restore on verified win/closure.
   if(!in_array($d['status']??null,['won','warning_closed'],true))$sum+=$d['amount'];
  }
  return min($original,$sum);
 }
 public function event(array $object):void{
  $payment=$object['payment_intent']??null;
  if(!is_string($payment)&&is_string($object['charge']??null)&&preg_match('/^ch_[A-Za-z0-9_]+$/D',$object['charge'])){
   $payment=$this->get('charges/'.$object['charge'])['payment_intent']??null;
  }
  if(!is_string($payment)||!preg_match('/^pi_[A-Za-z0-9_]{1,100}$/D',$payment))return;
  $order=BillingOrder::where('purpose','gateway_credits')->where('test_mode',false)->where('stripe_payment',$payment)->first();
  if(!$order){
   $pi=$this->get('payment_intents/'.$payment);
   $ref=$pi['metadata']['order_reference']??null;
   if(!is_string($ref)||!Str::isUuid($ref))return;
   $order=BillingOrder::where('purpose','gateway_credits')->where('test_mode',false)->where('reference',$ref)->first();
   if(!$order)return;
   // A refund/dispute event may arrive before the checkout completion event.
   abort_unless($order->stripe_payment===$payment,409,'Awaiting original payment reconciliation.');
  }
  $this->sync($order);
 }
 public function sync(BillingOrder $order):int{
  abort_unless(app(StripeCheckout::class)->gatewaySettlementEnabled(),503);
  return DB::transaction(function()use($order){
   Organisation::lockForUpdate()->findOrFail($order->organisation_id);
   $o=BillingOrder::lockForUpdate()->findOrFail($order->id);
   $payment=$o->stripe_payment;
   abort_unless($o->purpose==='gateway_credits'&&!$o->test_mode&&$o->status==='paid'&&$o->currency==='GBP'&&is_string($payment)&&preg_match('/^pi_[A-Za-z0-9_]{1,100}$/D',$payment),409);
   abort_unless(DB::table('gateway_credit_entries')->where('organisation_id',$o->organisation_id)->where('reference','stripe:'.$payment)->where('amount_minor',$o->amount_minor)->exists(),409);
   // Fetch while holding the organisation lock so concurrent webhook deliveries cannot
   // write an older snapshot after a newer snapshot. Bounded requests, no automatic retries.
   $pi=$this->get('payment_intents/'.$payment);
   abort_unless(($pi['id']??null)===$payment&&($pi['livemode']??null)===true&&($pi['currency']??null)==='gbp'&&($pi['amount_received']??null)===$o->amount_minor,409);
   $refunds=$this->get('refunds',['payment_intent'=>$payment,'limit'=>100]);
   $disputes=$this->get('disputes',['payment_intent'=>$payment,'limit'=>100]);
   foreach([$refunds,$disputes] as $list){
    abort_unless(($list['has_more']??null)===false&&is_array($list['data']??null),409,'Payment requires manual review of complete adjustment history.');
    foreach($list['data'] as $item)abort_unless(($item['payment_intent']??null)===$payment,409);
   }
   $target=self::target($o->amount_minor,$refunds['data'],$disputes['data']);
   app(GatewayWallet::class)->adjustPayment($o->organisation_id,$payment,$o->amount_minor,$target);
   return $target;
  });
 }
}
