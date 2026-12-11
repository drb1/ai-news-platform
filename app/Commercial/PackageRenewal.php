<?php
namespace App\Commercial;

use App\Billing\StripeCheckout;
use App\Models\{BillingOrder,CustomerAccount,Licence,Organisation,Website};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One paid package period, one existing licence and one existing hosting statement. */
final class PackageRenewal{
 public static function ownsHosting(int $org):bool{
  return DB::table('commercial_orders as co')->join('billing_orders as bo','bo.commercial_order_id','=','co.id')
   ->where('co.provisioned_organisation_id',$org)->where('bo.organisation_id',$org)
   ->where('bo.purpose','publisher_package')->where('bo.test_mode',false)->where('bo.status','paid')->exists();
 }
 public static function end(CarbonImmutable $start,string $period):CarbonImmutable{
  abort_unless(in_array($period,['monthly','annual'],true),409);
  return $period==='annual'?$start->addYearNoOverflow():$start->addMonthNoOverflow();
 }
 /** Caller locks the organisation before changing billing state. */
 private function terms(object $order,bool $lock=false):array{
  abort_unless($order->status==='fulfilled'&&$order->provisioned_organisation_id&&$order->package_quote,409);
  $org=(int)$order->provisioned_organisation_id;
  $details=json_decode($order->onboarding_details??'{}',true,512,JSON_THROW_ON_ERROR);
  abort_if(!empty($details['payment_review']),409,'Contact support about the previous payment.');
  $first=BillingOrder::where('commercial_order_id',$order->id)->where('organisation_id',$org)->where('purpose','publisher_package')->where('test_mode',false)->where('status','paid')->sole();
  $quote=json_decode($order->package_quote,true,512,JSON_THROW_ON_ERROR);
  $h=$quote['hosting']??null;$period=$quote['software_period']??null;
  abort_unless($h&&$quote['currency']==='GBP'&&in_array($period,['monthly','annual'],true)&&$h['interval']===$period,409);
  $sites=Website::where('organisation_id',$org);$licences=Licence::where('organisation_id',$org);
  $site=($lock?$sites->lockForUpdate():$sites)->sole();
  $lic=($lock?$licences->lockForUpdate():$licences)->sole();
  $contracts=DB::table('hosting_contracts')->where('publisher_site_id',$site->id);
  $contract=($lock?$contracts->lockForUpdate():$contracts)->first();
  abort_unless($site->active&&!$site->remote_server_id&&$site->domain_verified_at&&\App\Tenancy\PlatformDomains::managed($site->domain)
   &&$lic->status==='active'&&$lic->kind==='subscription'&&$lic->ends_at&&(int)$lic->plan_id===(int)$quote['plan_id']
   &&$contract&&$contract->next_bill_on&&(int)$contract->hosting_package_id===(int)$h['id']
   &&(int)$contract->monthly_price_pence===(int)$h['monthly_pence']&&$contract->billing_interval===$period,409,'Service terms changed; contact support.');
  $start=CarbonImmutable::parse($contract->next_bill_on,'UTC')->startOfDay();
  abort_unless($lic->ends_at->equalTo($start),409,'Software and hosting terms are not aligned.');
  $end=self::end($start,$period);
  $hosting=(int)$h['first_period_pence'];$software=(int)$quote['software_amount_minor'];$total=$software+$hosting;
  abort_unless($hosting>0&&$software>0&&$total>=30&&$total<=1000000&&$first->amount_minor===$total,409);
  // Never compete with the separate hosting invoice or mandate path.
  abort_if(DB::table('hosting_invoices')->where('hosting_contract_id',$contract->id)->where(fn($q)=>$q->where('state','open')->orWhere('period_start','>=',$start->toDateString()))->exists(),409,'Existing hosting statements require review.');
  return ['site_id'=>(int)$site->id,'contract_id'=>(int)$contract->id,'licence_id'=>(int)$lic->id,'plan_id'=>(int)$lic->plan_id,
   'period'=>$period,'start'=>$start->toDateString(),'end'=>$end->toDateString(),'software'=>$software,'hosting'=>$hosting,'total'=>$total,'user_id'=>(int)$first->user_id];
 }
 private function window(array $terms):bool{
  $now=now('UTC');return $now->gte(CarbonImmutable::parse($terms['start'],'UTC')->subDays(14))&&$now->lt(CarbonImmutable::parse($terms['end'],'UTC'));
 }
 public function offer(object $order):?array{
  if(!app(StripeCheckout::class)->renewalLiveEnabled())return null;
  try{$terms=$this->terms($order);return $this->window($terms)?$terms:null;}catch(\Throwable){return null;}
 }
 public function mandateTerms(int $customer,int $orderId,bool $lock=false):array{
  $candidate=DB::table('commercial_orders')->where('id',$orderId)->where('customer_account_id',$customer)->first();
  abort_unless($candidate&&$candidate->provisioned_organisation_id,404);
  if($lock)Organisation::lockForUpdate()->findOrFail($candidate->provisioned_organisation_id);
  $q=DB::table('commercial_orders')->where('id',$orderId)->where('customer_account_id',$customer);
  $order=($lock?$q->lockForUpdate():$q)->first();
  abort_unless($order&&(int)$order->provisioned_organisation_id===(int)$candidate->provisioned_organisation_id&&DB::table('customer_organisations')->where('customer_account_id',$customer)->where('organisation_id',$order->provisioned_organisation_id)->exists(),403);
  $agreement=app(CommercialTerms::class)->latest();
  abort_unless($agreement&&DB::table('commercial_agreement_acceptances')->where('customer_account_id',$customer)->where('commercial_agreement_id',$agreement->id)->exists(),422,'Accept the current agreement first.');
  return $this->terms($order,$lock);
 }
 public function create(CustomerAccount $customer,int $orderId,string $start,int $amount,?int $mandateId=null):BillingOrder{
  abort_unless(app(StripeCheckout::class)->renewalLiveEnabled(),503);
  // Customer lock held by controller; organisation -> order -> service locks.
  $candidate=DB::table('commercial_orders')->where('id',$orderId)->where('customer_account_id',$customer->id)->first();
  abort_unless($candidate&&$candidate->provisioned_organisation_id,404);
  Organisation::lockForUpdate()->findOrFail($candidate->provisioned_organisation_id);
  $order=DB::table('commercial_orders')->where('id',$orderId)->where('customer_account_id',$customer->id)->lockForUpdate()->first();
  abort_unless($order&&(int)$order->provisioned_organisation_id===(int)$candidate->provisioned_organisation_id&&DB::table('customer_organisations')->where('customer_account_id',$customer->id)->where('organisation_id',$order->provisioned_organisation_id)->exists(),403);
  $terms=$this->terms($order,true);
  abort_unless($this->window($terms)&&$terms['start']===$start&&$terms['total']===$amount,409,'Renewal terms changed. Review the current offer.');
  $agreement=app(CommercialTerms::class)->latest();
  abort_unless($agreement&&DB::table('commercial_agreement_acceptances')->where('customer_account_id',$customer->id)->where('commercial_agreement_id',$agreement->id)->exists(),422,'Accept the current customer agreement first.');
  $existing=BillingOrder::where('organisation_id',$order->provisioned_organisation_id)->where('purpose','publisher_renewal')->where('test_mode',false)->whereIn('status',['pending','review'])->lockForUpdate()->first();
  if($mandateId){
   abort_if($existing||BillingOrder::where('organisation_id',$order->provisioned_organisation_id)->where('purpose','publisher_renewal')->where('test_mode',false)->where('renewal_terms->start',$start)->exists(),409,'Renewal already attempted.');
  }
  if($existing){abort_unless(!$existing->hosting_autopay_mandate_id&&$existing->status==='pending'&&(int)$existing->commercial_order_id===$orderId&&$existing->renewal_terms==$terms,409,'An existing renewal requires review.');return $existing;}
  return BillingOrder::create(['reference'=>(string)Str::uuid(),'organisation_id'=>$order->provisioned_organisation_id,'commercial_order_id'=>$orderId,'user_id'=>$terms['user_id'],'plan_id'=>$terms['plan_id'],'purpose'=>'publisher_renewal','period'=>$terms['period'],'currency'=>'GBP','amount_minor'=>$terms['total'],'renewal_terms'=>$terms,'hosting_autopay_mandate_id'=>$mandateId,'status'=>'pending','test_mode'=>false]);
 }
 /** Invoked inside the signed payment settlement transaction, under organisation lock. */
 public function activate(BillingOrder $payment):void{
  abort_unless($payment->purpose==='publisher_renewal'&&!$payment->test_mode&&$payment->status==='pending'&&$payment->currency==='GBP'&&$payment->paid_at&&is_string($payment->stripe_payment)&&preg_match('/^pi_[A-Za-z0-9_]+$/D',$payment->stripe_payment),409);
  $order=DB::table('commercial_orders')->where('id',$payment->commercial_order_id)->lockForUpdate()->first();
  abort_unless($order&&(int)$order->provisioned_organisation_id===(int)$payment->organisation_id,409);
  $terms=$this->terms($order,true);
  abort_unless($payment->renewal_terms==$terms&&$payment->amount_minor===$terms['total']&&(int)$payment->plan_id===$terms['plan_id']&&$payment->period===$terms['period']&&now('UTC')->lt(CarbonImmutable::parse($terms['end'],'UTC')),409,'Paid renewal requires manual reconciliation.');
  DB::table('hosting_invoices')->insert(['hosting_contract_id'=>$terms['contract_id'],'period_start'=>$terms['start'],'period_end'=>$terms['end'],'amount_pence'=>$terms['hosting'],'state'=>'paid','payment_reference'=>$payment->stripe_payment,'paid_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  DB::table('hosting_contracts')->where('id',$terms['contract_id'])->update(['next_bill_on'=>$terms['end'],'updated_at'=>now()]);
  Licence::findOrFail($terms['licence_id'])->update(['ends_at'=>CarbonImmutable::parse($terms['end'],'UTC')]);
  app(CustomerNotices::class)->queue((int)$order->customer_account_id,'renewal-paid:'.$payment->id,'Publishing subscription renewed','Your software and hosting renewal has been confirmed. Your next renewal date is '.$terms['end'].' (UTC).');
 }
}
