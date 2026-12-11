<?php
namespace App\Console\Commands;
use App\Billing\StripeCheckout;
use App\Models\BillingOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
final class ReconcileGatewayCredit extends Command{
 protected $signature='billing:reconcile-gateway-credit {reference} {session} {--organisation=} {--confirm} {--adjustments}';
 protected $description='Reconcile an existing gateway credit, publisher package or renewal order against Stripe; never creates a payment';
 public function handle(StripeCheckout $stripe):int{
  $ref=(string)$this->argument('reference');$org=(string)$this->option('organisation');
  if(!$this->option('confirm')||!Str::isUuid($ref)||!ctype_digit($org)){$this->error('Exact order reference, organisation ID and --confirm required.');return 1;}
  $order=BillingOrder::where('reference',$ref)->where('organisation_id',(int)$org)->whereIn('purpose',['gateway_credits','publisher_package','publisher_renewal'])->where('test_mode',false)->first();
  if(!$order){$this->error('Order not found.');return 1;}
  try{$this->info('Order state: '.($order->hosting_autopay_mandate_id?app(\App\Commercial\PackageAutopay::class)->reconcile($order,(string)$this->argument('session')):$stripe->reconcile($ref,(string)$this->argument('session'))));
   if($this->option('adjustments')){$amount=app(\App\Billing\GatewayPaymentAdjustments::class)->sync($order->fresh());$this->info('Verified refund/dispute reserve (pence): '.$amount);}return 0;}
  catch(\Throwable){$this->error('Unable to reconcile. No new payment created. Verify the existing Checkout Session or PaymentIntent in Stripe.');return 1;}
 }
}
