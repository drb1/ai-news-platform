<?php
namespace App\Commercial;

use App\Models\{BillingOrder,CustomerAccount,Licence,Organisation,Website};
use App\Tenancy\PlatformDomains;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Combined package renewal, using the existing agreement, licence, hosting contract and payment order. */
final class PublisherRenewals{
 public const PURPOSE='publisher_renewal';
 public static function enabled():bool{return !config('remote.mode')&&(bool)config('commercial.package_renewals_enabled');}
 /** A paid combined first term owns hosting billing, regardless of temporary checkout flags. */
 public static function combinedOrganisations(){
  return BillingOrder::query()->where('purpose','publisher_package')->where('test_mode',false)->where('status','paid')->whereNotNull('commercial_order_id')->select('organisation_id');
 }
 public static function combinedSiteIds(){
  return Website::query()->whereIn('organisation_id',self::combinedOrganisations())->select('id');
 }
 public function state(object $order,bool $lock=false):array{
  abort_unless($order->status==='fulfilled'&&$order->provisioned_organisation_id&&$order->package_quote&&$order->onboarding_details,409);
  $q=json_decode($order->package_quote,true,512,JSON_THROW_ON_ERROR);
  $details=json_decode($order->onboarding_details,true,512,JSON_THROW_ON_ERROR);
  abort_unless(empty($details['payment_review'])&&empty($details['cancel_at_end'])&&$q['currency']==='GBP'&&!empty($q['hosting'])&&in_array($q['software_period'],['monthly','annual'],true)&&$q['software_period']===$q['hosting']['interval'],409,'Package terms or payment require operator review.');
  $first=BillingOrder::where('commercial_order_id',$order->id)->where('organisation_id',$order->provisioned_organisation_id)->where('purpose','publisher_package')->where('test_mode',false)->where('status','paid')->sole();
  $licQuery=Licence::where('organisation_id',$first->organisation_id)->with('plan');
  $lic=($lock?$licQuery->lockForUpdate():$licQuery)->sole();
  $siteQuery=Website::where('organisation_id',$first->organisation_id);
  $site=($lock?$siteQuery->lockForUpdate():$siteQuery)->sole();
  $contractQuery=DB::table('hosting_contracts')->where('publisher_site_id',$site->id);
  $contract=($lock?$contractQuery->lockForUpdate():$contractQuery)->first();
  abort_unless($lic->kind==='subscription'&&$lic->status==='active'&&$lic->ends_at&&(int)$lic->plan_id===(int)$q['plan_id']&&$lic->plan&&$lic->plan->included_ai_daily==$q['included_ai_daily']&&$lic->plan->features==$q['features']&&(int)$lic->plan->website_limit===(int)$q['website_limit']&&(int)$lic->plan->editor_limit===(int)$q['editor_limit']&&$lic->ai_mode===($q['included_ai_daily']!==null?'gateway':'disabled'),409,'Licence changed or suspended.');
  abort_unless(!$site->remote_server_id&&$site->domain_verified_at&&PlatformDomains::managed($site->domain)&&($site->active||(($details['renewal_expired']??null)===$lic->ends_at->copy()->utc()->toDateString()&&config('commercial.self_service_wildcard_ready'))),409,'Website needs operator review.');
  $start=CarbonImmutable::parse($lic->ends_at)->utc()->startOfDay();
  abort_unless($lic->ends_at->copy()->utc()->format('H:i:s')==='00:00:00'&&$contract&&$contract->next_bill_on===$start->toDateString()&&(int)$contract->hosting_package_id===(int)$q['hosting']['id']&&(int)$contract->monthly_price_pence===(int)$q['hosting']['monthly_pence']&&$contract->billing_interval===$q['hosting']['interval']&&\App\Hosting\StoragePolicy::decode($contract->storage_policy)==$q['hosting']['storage_policy'],409,'Hosting terms changed; reconcile before renewal.');
  $end=$q['software_period']==='annual'?$start->addYearNoOverflow():$start->addMonthNoOverflow();
  $hosting=(int)$q['hosting']['first_period_pence'];$total=(int)$q['software_amount_minor']+$hosting;
  abort_unless($total>=30&&$total<=1000000&&$hosting>0,409);
  // A separate statement or payment mandate must never collect the same period.
  abort_if(DB::table('hosting_invoices')->where('hosting_contract_id',$contract->id)->where('period_end','>',$start->toDateString())->exists(),409,'A separate hosting statement overlaps this renewal. Contact support.');
  abort_if(DB::table('hosting_autopay_mandates')->where('kind','shared')->where('service_id',$contract->id)->whereIn('state',['creating','awaiting','active'])->exists(),409,'Separate hosting autopay must be reconciled.');
  return compact('q','details','first','lic','site','contract','start','end','total','hosting');
 }
 public function reserve(int $customer,int $version,int $orderId,int $amount,string $period):BillingOrder{
  abort_unless(self::enabled()&&app(\App\Billing\StripeCheckout::class)->packageLiveEnabled(),503);
  return DB::transaction(function()use($customer,$version,$orderId,$amount,$period){
   $a=CustomerAccount::lockForUpdate()->findOrFail($customer);
   abort_unless($a->active&&CustomerSecurity::verified($a)&&$a->setup_hash===null&&$a->session_version===$version,403);
   $candidate=DB::table('commercial_orders')->where('id',$orderId)->where('customer_account_id',$customer)->first();abort_unless($candidate&&$candidate->provisioned_organisation_id,404);
   Organisation::lockForUpdate()->findOrFail($candidate->provisioned_organisation_id);
   $o=DB::table('commercial_orders')->where('id',$orderId)->where('customer_account_id',$customer)->lockForUpdate()->first();abort_unless($o,404);
   $s=$this->state($o,true);
   $today=CarbonImmutable::today('UTC');
   abort_unless($s['start']->lte($today->addDays(30))&&$s['end']->gt($today)&&$amount===$s['total']&&$period===$s['start']->toDateString(),409,'Renewal terms changed or period is no longer available.');
   $agreement=app(CommercialTerms::class)->latest();
   abort_unless($agreement&&DB::table('commercial_agreement_acceptances')->where('customer_account_id',$customer)->where('commercial_agreement_id',$agreement->id)->exists(),422,'Accept the current agreement before renewing.');
   $pending=BillingOrder::where('commercial_order_id',$o->id)->where('purpose',self::PURPOSE)->where('test_mode',false)->whereIn('status',['pending','review'])->lockForUpdate()->first();
   if($pending){
    abort_unless($pending->status==='pending'&&$pending->service_period_start===$period&&$pending->amount_minor===$amount&&$pending->stripe_session,409,'Existing renewal requires reconciliation.');
    return $pending;
   }
   abort_if(BillingOrder::where('commercial_order_id',$o->id)->where('purpose',self::PURPOSE)->where('service_period_start',$period)->where('status','paid')->exists(),409,'Period already paid.');
   return BillingOrder::create(['reference'=>(string)Str::uuid(),'organisation_id'=>$s['first']->organisation_id,'user_id'=>$s['first']->user_id,'plan_id'=>$s['lic']->plan_id,'commercial_order_id'=>$o->id,'purpose'=>self::PURPOSE,'period'=>$s['q']['software_period'],'currency'=>'GBP','amount_minor'=>$amount,'service_period_start'=>$period,'service_period_end'=>$s['end']->toDateString(),'status'=>'pending','test_mode'=>false]);
  });
 }
 /** Called only by the existing verified payment settlement inside organisation lock. */
 public function settle(BillingOrder $payment):void{
  abort_unless($payment->purpose===self::PURPOSE&&!$payment->test_mode&&$payment->status==='pending'&&$payment->paid_at&&$payment->stripe_payment,409);
  $o=DB::table('commercial_orders')->where('id',$payment->commercial_order_id)->lockForUpdate()->first();
  abort_unless($o&&(int)$o->provisioned_organisation_id===(int)$payment->organisation_id,409);
  $s=$this->state($o,true);
  abort_unless($payment->service_period_start===$s['start']->toDateString()&&$payment->service_period_end===$s['end']->toDateString()&&$payment->amount_minor===$s['total']&&(int)$payment->plan_id===(int)$s['lic']->plan_id&&$s['end']->gt(now('UTC')),409,'Verified payment requires manual renewal review.');
  DB::table('hosting_invoices')->insert(['hosting_contract_id'=>$s['contract']->id,'period_start'=>$s['start']->toDateString(),'period_end'=>$s['end']->toDateString(),'amount_pence'=>$s['hosting'],'state'=>'paid','payment_reference'=>$payment->stripe_payment,'paid_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  DB::table('hosting_contracts')->where('id',$s['contract']->id)->update(['next_bill_on'=>$s['end']->toDateString(),'updated_at'=>now()]);
  $s['lic']->update(['ends_at'=>$s['end']]);
  if(!empty($s['details']['renewal_expired'])){$s['site']->update(['active'=>true]);unset($s['details']['renewal_expired']);DB::table('commercial_orders')->where('id',$o->id)->update(['onboarding_details'=>json_encode($s['details'],JSON_THROW_ON_ERROR),'updated_at'=>now()]);}
  app(CustomerNotices::class)->queue($o->customer_account_id,'renewed:'.$payment->id,'Subscription renewed','Your publishing subscription is renewed through '.$s['end']->toDateString().' (exclusive). Sign in to your customer portal.');
 }
 /** Scheduled reminders and opt-in expiry enforcement. Never creates or charges a payment. */
 public function maintain(int $limit=100):int{
  if(!self::enabled())return 0;
  $today=CarbonImmutable::today('UTC');$count=0;$cursor=(int)\Illuminate\Support\Facades\Cache::get('commercial:renewals:cursor',0);$last=$cursor;$scanned=0;
  $orders=DB::table('commercial_orders')->where('status','fulfilled')->whereIn('provisioned_organisation_id',self::combinedOrganisations())->whereIn('provisioned_organisation_id',Licence::where('kind','subscription')->where('ends_at','<=',$today->addDays(14))->select('organisation_id'))->where('id','>',$cursor)->orderBy('id')->limit(max(1,min(500,$limit)))->get();
  foreach($orders as $candidate){
   $last=(int)$candidate->id;$scanned++;
   try{$changed=DB::transaction(function()use($candidate,$today){
    Organisation::lockForUpdate()->findOrFail($candidate->provisioned_organisation_id);
    $o=DB::table('commercial_orders')->where('id',$candidate->id)->lockForUpdate()->first();if(!$o)return false;
    $s=$this->state($o,true);$due=$s['start']->toDateString();
    $days=(int)$today->diffInDays($s['start'],false);
    $notice=app(CustomerNotices::class);
    $stage=$days>7?'14':($days>0?'7':($days===0?'due':'overdue'));
    $notice->queue($o->customer_account_id,'renewal:'.$o->id.':'.$due.':'.$stage,'Publishing subscription renewal','Your package renewal is due '.$due.'. Amount GBP '.number_format($s['total']/100,2).'. Sign in to Orders to renew. No automatic card charge.');
    if($days<=0)$notice->operator($o->customer_account_id,'renewal:'.$o->id.':'.$due.':'.$stage,'Publishing renewal due','Order #'.$o->id.' is due '.$due.'.');
    if(config('commercial.package_expiry_enforced')&&$days<=-max(0,min(30,(int)config('commercial.package_grace_days')))&&$s['site']->active){
     $s['site']->update(['active'=>false]);$s['details']['renewal_expired']=$due;
     DB::table('commercial_orders')->where('id',$o->id)->update(['onboarding_details'=>json_encode($s['details'],JSON_THROW_ON_ERROR),'updated_at'=>now()]);
     $notice->queue($o->customer_account_id,'expiry:'.$o->id.':'.$due,'Publishing website paused','Your renewal is overdue. Your website is paused; content is preserved. Renew the outstanding term or contact support.');
     $notice->operator($o->customer_account_id,'expiry:'.$o->id.':'.$due,'Publishing website paused','Order #'.$o->id.' has passed its renewal grace period.');
     return true;
    }
    return false;
   });if($changed)$count++;}catch(\Throwable $e){\Illuminate\Support\Facades\Log::warning('Package renewal requires review',['order_id'=>$candidate->id,'exception'=>get_class($e)]);}
  }
  \Illuminate\Support\Facades\Cache::put('commercial:renewals:cursor',$scanned<max(1,min(500,$limit))?0:$last,86400);
  return $count;
 }
}
