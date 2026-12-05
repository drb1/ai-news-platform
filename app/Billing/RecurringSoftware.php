<?php
namespace App\Billing;
use App\Models\{BillingOrder,Licence,Organisation};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Carbon;
final class RecurringSoftware{
 private function client(){return Http::withToken(config('billing.stripe_secret'))->withHeaders(['Stripe-Version'=>'2024-06-20'])->withOptions(['allow_redirects'=>false])->acceptJson()->connectTimeout(5)->timeout(20);}
 private function valid(string $value,string $prefix):bool{return preg_match('/^'.preg_quote($prefix,'/').'[A-Za-z0-9_]{1,200}$/D',$value)===1;}
 public function invoice(string $invoiceId):void{
  abort_unless(app(StripeCheckout::class)->live()&&$this->valid($invoiceId,'in_'),400);
  // Retrieve authoritative records in a pinned API version, independent of webhook version.
  $invoice=$this->client()->get('https://api.stripe.com/v1/invoices/'.$invoiceId)->throw()->json();
  if(($invoice['livemode']??null)!==true||($invoice['status']??null)!=='paid'||($invoice['paid_out_of_band']??true)!==false||!in_array($invoice['billing_reason']??null,['subscription_create','subscription_cycle'],true))return;
  $subId=(string)($invoice['subscription']??'');if(!$this->valid($subId,'sub_'))return;
  $sub=$this->client()->get('https://api.stripe.com/v1/subscriptions/'.$subId)->throw()->json();
  $ref=$sub['metadata']['order_reference']??null;if(!is_string($ref)||!\Illuminate\Support\Str::isUuid($ref))return;
  $order=BillingOrder::where('reference',$ref)->where('purpose','software_recurring')->where('test_mode',false)->first();if(!$order)return;
  if(DB::table('software_billing_invoices')->where('stripe_invoice',$invoiceId)->exists())return;
  abort_unless($order->stripe_session,409,'Checkout not reconciled.');
  $session=$this->client()->get('https://api.stripe.com/v1/checkout/sessions/'.$order->stripe_session)->throw()->json();
  abort_unless(($session['subscription']??null)===$subId&&($session['client_reference_id']??null)===$ref&&($session['livemode']??null)===true&&($sub['livemode']??null)===true&&($invoice['customer']??null)===($sub['customer']??null)&&($session['customer']??null)===($sub['customer']??null),409,'Subscription identity mismatch.');
  $line=$invoice['lines']['data'][0]??[];$start=$line['period']['start']??0;$end=$line['period']['end']??0;
  $amount=$invoice['amount_paid']??null;$currency=strtoupper((string)($invoice['currency']??''));
  $valid=is_int($start)&&is_int($end)&&$start>0&&$end>$start&&$end-$start<=($order->period==='annual'?370:32)*86400&&$end<=now()->addDays(375)->timestamp
   &&($invoice['lines']['has_more']??true)===false&&count($invoice['lines']['data']??[])===1&&($line['type']??null)==='subscription'&&($line['proration']??true)===false
   &&($line['quantity']??null)===1&&($line['price']['recurring']['interval']??null)===($order->period==='annual'?'year':'month')&&($line['price']['recurring']['interval_count']??null)===1&&($line['price']['unit_amount']??null)===$order->amount_minor
   &&$amount===$order->amount_minor&&$currency===$order->currency&&($invoice['amount_remaining']??null)===0;
  abort_unless($valid,409,'Invoice needs manual reconciliation; no entitlement extended.');
  DB::transaction(function()use($order,$invoiceId,$subId,$sub,$start,$end,$amount,$currency){
   Organisation::lockForUpdate()->findOrFail($order->organisation_id);$o=BillingOrder::lockForUpdate()->findOrFail($order->id);
   if(DB::table('software_billing_invoices')->where('stripe_invoice',$invoiceId)->exists())return;
   abort_if($o->stripe_subscription&&$o->stripe_subscription!==$subId,409);
   $lic=Licence::where('organisation_id',$o->organisation_id)->lockForUpdate()->firstOrFail();
   $ok=$lic->status==='active'&&$lic->kind==='subscription'&&$lic->plan_id===$o->plan_id&&in_array($o->status,['pending','paid','cancelled'],true);
   DB::table('software_billing_invoices')->insert(['billing_order_id'=>$o->id,'stripe_invoice'=>$invoiceId,'amount_minor'=>$amount,'currency'=>$currency,'period_start'=>Carbon::createFromTimestampUTC($start),'period_end'=>Carbon::createFromTimestampUTC($end),'status'=>$ok?'fulfilled':'review','created_at'=>now(),'updated_at'=>now()]);
   $o->update(['stripe_subscription'=>$subId,'cancel_at_period_end'=>(bool)($sub['cancel_at_period_end']??false),'status'=>$ok?(($sub['status']??null)==='canceled'?'cancelled':'paid'):'review','paid_at'=>$o->paid_at??now()]);
   if($ok&&(!$lic->ends_at||$lic->ends_at->timestamp<$end))$lic->update(['ends_at'=>Carbon::createFromTimestampUTC($end)]);
  },3);
 }
 public function cancel(BillingOrder $order):void{
  abort_unless(app(StripeCheckout::class)->live()&&!$order->test_mode&&$order->purpose==='software_recurring'&&$this->valid((string)$order->stripe_subscription,'sub_'),403);
  $sub=$this->client()->asForm()->post('https://api.stripe.com/v1/subscriptions/'.$order->stripe_subscription,['cancel_at_period_end'=>'true'])->throw()->json();
  abort_unless(($sub['id']??null)===$order->stripe_subscription&&($sub['cancel_at_period_end']??null)===true,502);$order->update(['cancel_at_period_end'=>true]);
 }
 public function deleted(string $sub):void{
  // Signed deletion event stops future renewals, never erases already-paid time.
  if(!$this->valid($sub,'sub_'))return;
  DB::transaction(function()use($sub){$o=BillingOrder::where('stripe_subscription',$sub)->where('purpose','software_recurring')->where('test_mode',false)->first();if(!$o)return;Organisation::lockForUpdate()->findOrFail($o->organisation_id);$o->refresh();if($o->status!=='review')$o->update(['status'=>'cancelled','cancel_at_period_end'=>true]);});
 }
}
