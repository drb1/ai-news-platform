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
 public function terms(object $order,bool $lock=false,bool $currentOnly=false):array{
  abort_unless($order->status==='fulfilled'&&$order->provisioned_organisation_id&&$order->package_quote,409);
  $org=(int)$order->provisioned_organisation_id;
  $details=json_decode($order->onboarding_details??'{}',true,512,JSON_THROW_ON_ERROR);
  abort_if(!empty($details['payment_review']),409,'Contact support about the previous payment.');
  $original=json_decode($order->package_quote,true,512,JSON_THROW_ON_ERROR);
  $quote=$details['current_quote']??$original;
  abort_if(config('remote.mode'),404);
  $first=BillingOrder::where('commercial_order_id',$order->id)->where('organisation_id',$org)->where('purpose','publisher_package')->where('test_mode',false)->where('status','paid')->first();
  if($original['hosting'])abort_unless($first&&$first->amount_minor===$original['software_amount_minor']+$original['hosting']['first_period_pence'],409);
  $h=$quote['hosting']??null;$period=$quote['software_period']??null;
  abort_unless($quote['currency']==='GBP'&&in_array($period,['monthly','annual'],true)&&(!$h||$h['interval']===$period),409);
  $sites=Website::where('organisation_id',$org);$licences=Licence::where('organisation_id',$org);
  $site=($lock?$sites->lockForUpdate():$sites)->sole();
  $lic=($lock?$licences->lockForUpdate():$licences)->sole();
  $contracts=DB::table('hosting_contracts')->where('publisher_site_id',$site->id);
  $contract=($lock?$contracts->lockForUpdate():$contracts)->first();
  $billingSuspended=($details['billing_suspended']??null)===$lic->ends_at?->utc()->toDateString()&&$lic->status==='suspended'&&!$site->active
   &&($details['billing_suspend_licence_updated_at']??null)===$lic->getRawOriginal('updated_at')&&($details['billing_suspend_site_updated_at']??null)===$site->getRawOriginal('updated_at');
  abort_unless(($site->active&&$lic->status==='active'||$billingSuspended)&&!$site->remote_server_id&&$site->domain_verified_at
   &&$lic->kind==='subscription'&&$lic->ends_at&&(int)$lic->plan_id===(int)$quote['plan_id'],409,'Service terms changed; contact support.');
  if(!$currentOnly)abort_if(!empty($details['cancel_at']),409,'Subscription is scheduled to end.');
  $start=CarbonImmutable::instance($lic->ends_at)->utc();
  if($h){
   abort_unless(\App\Tenancy\PlatformDomains::managed($site->domain)&&$contract&&$contract->next_bill_on&&(int)$contract->hosting_package_id===(int)$h['id']&&(int)$contract->monthly_price_pence===(int)$h['monthly_pence']&&$contract->billing_interval===$period&&$start->equalTo(CarbonImmutable::parse($contract->next_bill_on,'UTC')),409,'Software and hosting terms are not aligned.');
   abort_if(DB::table('hosting_invoices')->where('hosting_contract_id',$contract->id)->where(fn($q)=>$q->where('state','open')->orWhere('period_start','>=',$start->toDateString()))->exists(),409,'Existing hosting statements require review.');
  }else abort_if($contract,409,'Separate hosting terms require operator review.');
  $next=!$currentOnly?($details['next_quote']??null):null;
  if($next){
   // Recheck catalogue, customer-visible price and limits at checkout/settlement.
   $price=\App\Models\PlanPrice::findOrFail($next['price_id']);
   $plan=\App\Models\Plan::findOrFail($price->plan_id);
   abort_unless($plan->active&&$price->currency==='GBP'&&$price->period===$next['software_period']&&in_array($price->period,['monthly','annual'],true)&&(int)$price->amount_minor===$next['software_amount_minor']&&(int)$plan->id===$next['plan_id']&&$plan->included_ai_daily==$next['included_ai_daily']&&$plan->features==$next['features']&&$site->members()->count()<=$next['editor_limit']&&(int)$plan->editor_limit===$next['editor_limit']&&(int)$plan->website_limit===$next['website_limit']&&$next['website_limit']>=1,409,'Requested plan terms changed.');
  }
  $selected=$next??$quote;
  $selectedPeriod=$selected['software_period'];$end=self::end($start,$selectedPeriod);
  $hosting=(int)($selected['hosting']['first_period_pence']??0);$software=(int)$selected['software_amount_minor'];$total=$software+$hosting;
  abort_unless($software>0&&$total>=30&&$total<=1000000,409);
  $user=$first?->user_id??$site->members()->wherePivot('role','owner')->orderBy('users.id')->value('users.id');
  abort_unless($user&&$site->members()->wherePivot('role','owner')->where('users.id',$user)->exists(),409,'Publisher owner changed; review billing identity.');
  $result=['site_id'=>(int)$site->id,'contract_id'=>$contract?(int)$contract->id:null,'licence_id'=>(int)$lic->id,'plan_id'=>(int)$selected['plan_id'],
   'period'=>$selectedPeriod,'start'=>$start->toDateString(),'end'=>$end->toDateString(),'software'=>$software,'hosting'=>$hosting,'total'=>$total,'user_id'=>(int)$user];
  if(!$h){$result['start_at']=$start->toIso8601String();$result['end_at']=$end->toIso8601String();}
  if($next){$result['next_quote']=$next;$result['eligible_until']=self::end($start,$period)->toIso8601String();}
  return $result;
 }
 private function window(array $terms):bool{
  $now=now('UTC');$start=CarbonImmutable::parse($terms['start_at']??$terms['start'],'UTC');
  return $now->gte(isset($terms['next_quote'])?$start:$start->subDays(14))&&$now->lt(CarbonImmutable::parse($terms['eligible_until']??$terms['end_at']??$terms['end'],'UTC'));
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
 public function create(CustomerAccount $customer,int $orderId,string $start,int $amount,?int $mandateId=null,?int $expectedPlan=null,?string $expectedPeriod=null):BillingOrder{
  abort_unless(app(StripeCheckout::class)->renewalLiveEnabled(),503);
  // Customer lock held by controller; organisation -> order -> service locks.
  $candidate=DB::table('commercial_orders')->where('id',$orderId)->where('customer_account_id',$customer->id)->first();
  abort_unless($candidate&&$candidate->provisioned_organisation_id,404);
  Organisation::lockForUpdate()->findOrFail($candidate->provisioned_organisation_id);
  $order=DB::table('commercial_orders')->where('id',$orderId)->where('customer_account_id',$customer->id)->lockForUpdate()->first();
  abort_unless($order&&(int)$order->provisioned_organisation_id===(int)$candidate->provisioned_organisation_id&&DB::table('customer_organisations')->where('customer_account_id',$customer->id)->where('organisation_id',$order->provisioned_organisation_id)->exists(),403);
  $terms=$this->terms($order,true);
  abort_unless($this->window($terms)&&$terms['start']===$start&&$terms['total']===$amount&&($expectedPlan===null||$expectedPlan===$terms['plan_id'])&&($expectedPeriod===null||$expectedPeriod===$terms['period']),409,'Renewal terms changed. Review the current offer.');
  $agreement=app(CommercialTerms::class)->latest();
  abort_unless($agreement&&DB::table('commercial_agreement_acceptances')->where('customer_account_id',$customer->id)->where('commercial_agreement_id',$agreement->id)->exists(),422,'Accept the current customer agreement first.');
  $existing=BillingOrder::where('organisation_id',$order->provisioned_organisation_id)->where('purpose','publisher_renewal')->where('test_mode',false)->whereIn('status',['pending','review'])->lockForUpdate()->first();
  if($mandateId){
   abort_if(isset($terms['next_quote'])||$existing||BillingOrder::where('organisation_id',$order->provisioned_organisation_id)->where('purpose','publisher_renewal')->where('test_mode',false)->where('renewal_terms->start',$start)->exists(),409,'Renewal already attempted.');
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
  abort_unless($payment->renewal_terms==$terms&&$payment->amount_minor===$terms['total']&&(int)$payment->plan_id===$terms['plan_id']&&$payment->period===$terms['period']&&(!isset($terms['next_quote'])||now('UTC')->gte(CarbonImmutable::parse($terms['start_at']??$terms['start'],'UTC')))&&now('UTC')->lt(CarbonImmutable::parse($terms['eligible_until']??$terms['end_at']??$terms['end'],'UTC')),409,'Paid renewal requires manual reconciliation.');
  if($terms['contract_id'])DB::table('hosting_invoices')->insert(['hosting_contract_id'=>$terms['contract_id'],'period_start'=>$terms['start'],'period_end'=>$terms['end'],'amount_pence'=>$terms['hosting'],'state'=>'paid','payment_reference'=>$payment->stripe_payment,'paid_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  if($terms['contract_id'])DB::table('hosting_contracts')->where('id',$terms['contract_id'])->update(['next_bill_on'=>$terms['end'],'billing_interval'=>$terms['period'],'updated_at'=>now()]);
  $lic=Licence::findOrFail($terms['licence_id']);
  $details=json_decode($order->onboarding_details??'{}',true,512,JSON_THROW_ON_ERROR);
  $changes=['ends_at'=>CarbonImmutable::parse($terms['end_at']??$terms['end'],'UTC'),'billing_grace_until'=>null];
  if(isset($terms['next_quote'])){
   $next=$terms['next_quote'];$changes['plan_id']=$next['plan_id'];
   $managed=$next['included_ai_daily']!==null;
   $changes['ai_mode']=$managed?'gateway':'disabled';
   if($managed){
    $daily=0;foreach($next['included_ai_daily'] as $kind=>$n)$daily+=(int)$n*\App\Services\GlobalAi::weight($kind);
    $daily=max(100,$daily*2);abort_if($daily>100000||$daily*31>1000000,409);
    $policy=DB::table('publisher_ai_policies')->where('organisation_id',$payment->organisation_id);
    if(!$policy->exists())$policy->insert(['organisation_id'=>$payment->organisation_id,'daily_units'=>$daily,'monthly_units'=>$daily*31,'created_at'=>now(),'updated_at'=>now()]);
    else $policy->update(['daily_units'=>$daily,'monthly_units'=>$daily*31,'updated_at'=>now()]);
   }
   $details['current_quote']=$next;unset($details['next_quote']);
  }
  if(isset($details['billing_suspended'])){
   abort_unless($details['billing_suspended']===$lic->ends_at?->utc()->toDateString()&&$lic->status==='suspended',409);
   $changes['status']='active';Website::findOrFail($terms['site_id'])->update(['active'=>true]);unset($details['billing_suspended'],$details['billing_suspend_licence_updated_at'],$details['billing_suspend_site_updated_at']);
  }
  $lic->update($changes);
  DB::table('commercial_orders')->where('id',$order->id)->update(['onboarding_details'=>json_encode($details,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
  app(CustomerNotices::class)->queue((int)$order->customer_account_id,'renewal-paid:'.$payment->id,'Publishing subscription renewed','Your publishing subscription renewal has been confirmed. Your next renewal date is '.$terms['end'].' (UTC).');
 }
}
