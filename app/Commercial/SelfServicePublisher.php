<?php
namespace App\Commercial;
use App\Billing\StripeCheckout;
use App\Editorial\{OwnerAccounts,PublisherBranding};
use App\Hosting\StoragePolicy;
use App\Models\{BillingOrder,CustomerAccount,Licence,Organisation,Plan,User,Website};
use App\Services\GlobalAi;
use App\Tenancy\PlatformDomains;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SelfServicePublisher{
 public static function rules():array{
  return ['publisher_name'=>'nullable|string|max:150','publisher_slug'=>'nullable|string|max:50|regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/D','custom_domain'=>'nullable|string|max:253','self_service'=>'sometimes|accepted']+PublisherBranding::rules();
 }
 public static function details(array $data):array{
  $name=trim((string)($data['publisher_name']??''));
  $slug=(string)($data['publisher_slug']??'');
  $custom=strtolower(trim((string)($data['custom_domain']??'')));
  $domain=null;
  if($custom!==''||$slug!==''){
   $domain=PlatformDomains::domainFor($custom,$slug);
   if(!PlatformDomains::validHost($domain)||Website::where('domain',$domain)->exists())throw ValidationException::withMessages(['custom_domain'=>'Choose a valid domain not already assigned on this platform. This is not domain registration or ownership verification.']);
  }
  return ['name'=>$name,'slug'=>$slug,'domain'=>$domain,'custom_domain'=>$custom!==''?$custom:null,'primary_color'=>$data['primary_color']??null,'secondary_color'=>$data['secondary_color']??null];
 }
 public function eligible(array $quote,array $details):bool{
  return config('commercial.self_service_enabled')&&config('commercial.self_service_wildcard_ready')&&app(StripeCheckout::class)->packageLiveEnabled()&&$quote['currency']==='GBP'&&$quote['hosting']&&($quote['hosting']['storage_policy']['type']??null)==='local'&&$details['name']!==''&&$details['slug']!==''&&$details['custom_domain']===null&&is_string($details['domain'])&&PlatformDomains::managed($details['domain'])&&$quote['software_period']!=='lifetime'&&$quote['software_period']===$quote['hosting']['interval'];
 }
 /** Within customer/order transaction. No active service or paid external provisioning before payment. */
 public function prepare(CustomerAccount $customer,int $orderId,array $quote,array $details,?UploadedFile $logo,?Website &$site,?string &$written):BillingOrder{
  abort_unless($this->eligible($quote,$details),422,'This package needs reviewed setup. Choose managed local hosting, a platform subdomain and matching subscription periods.');
  abort_if(DB::table('commercial_orders')->where('customer_account_id',$customer->id)->where('id','!=',$orderId)->whereNotNull('onboarding_details')->where('status','approved')->whereNotNull('provisioned_organisation_id')->exists(),409,'Finish the outstanding publisher setup first.');
  abort_if(Organisation::where('slug',$details['slug'])->exists()||Website::where('domain',$details['domain'])->exists(),409,'Publisher name or domain already reserved.');
  // Never attach an existing unrelated newsroom identity automatically.
  abort_if(User::whereRaw('LOWER(email) = ?',[$customer->email])->exists(),409,'Existing newsroom identity requires operator review.');
  $total=$quote['software_amount_minor']+$quote['hosting']['first_period_pence'];
  abort_unless($total>=30&&$total<=1000000,422,'Combined first-term price requires operator review.');
  $plan=Plan::lockForUpdate()->findOrFail($quote['plan_id']);$h=DB::table('hosting_packages')->where('id',$quote['hosting']['id'])->lockForUpdate()->first();abort_unless($h,409);
  $managed=$quote['included_ai_daily']!==null;
  $daily=0;if($managed)foreach($quote['included_ai_daily'] as $kind=>$n)$daily+=(int)$n*GlobalAi::weight($kind);
  $daily=max(100,$daily*2);
  abort_if($daily>100000||$daily*31>1000000,422,'Plan capacity requires operator review.');
  $d=['name'=>$details['name'],'slug'=>$details['slug'],'domain'=>$details['domain'],'kind'=>'subscription','ends_at'=>now()->addDay(),'media_storage_mode'=>'local','ai_service'=>$managed?'gateway':'disabled','daily_units'=>$daily,'monthly_units'=>$daily*31];
  $offer=['hosting_billing_interval'=>$quote['hosting']['interval'],'hosting_start_on'=>null];
  $onboarding=['type'=>'managed_hosting','plan_id'=>$plan->id,'plan_name'=>$plan->name,'currency'=>'GBP','software_period'=>$quote['software_period'],'software_amount_minor'=>$quote['software_amount_minor'],'custom_plan'=>false,'hosting_package_id'=>$h->id,'hosting_package_name'=>$h->name,'hosting_monthly_pence'=>(int)$h->price_pence,'hosting_interval'=>$quote['hosting']['interval'],'hosting_first_period_pence'=>$quote['hosting']['first_period_pence'],'hosting_start_on'=>null,'recorded_at'=>now()->toIso8601String()];
  [$org,$lic,$site]=app(PublisherProvisioning::class)->create($d,$plan,null,$onboarding,$h,$offer,$logo!==null,true);
  $owner=app(OwnerAccounts::class)->create($site,['owner_name'=>$customer->name,'owner_email'=>$customer->email,'password_setup'=>'email']);
  app(PublisherBranding::class)->apply($site,$details,$logo,$owner->id,$written);
  DB::table('customer_organisations')->insert(['customer_account_id'=>$customer->id,'organisation_id'=>$org->id]);
  DB::table('commercial_orders')->where('id',$orderId)->update(['status'=>'approved','provisioned_organisation_id'=>$org->id,'updated_at'=>now()]);
  return BillingOrder::create(['reference'=>(string)Str::uuid(),'organisation_id'=>$org->id,'user_id'=>$owner->id,'plan_id'=>$plan->id,'commercial_order_id'=>$orderId,'purpose'=>'publisher_package','period'=>$quote['software_period'],'currency'=>'GBP','amount_minor'=>$total,'status'=>'pending','test_mode'=>false]);
 }
 /** Called only by verified Stripe settlement inside organisation lock. */
 public function activate(BillingOrder $payment):void{
  abort_unless($payment->purpose==='publisher_package'&&!$payment->test_mode&&$payment->status==='pending'&&$payment->currency==='GBP'&&$payment->paid_at&&is_string($payment->stripe_payment)&&preg_match('/^pi_[A-Za-z0-9_]+$/D',$payment->stripe_payment),409);
  $order=DB::table('commercial_orders')->where('id',$payment->commercial_order_id)->lockForUpdate()->first();
  abort_unless($order&&$order->status==='approved'&&(int)$order->provisioned_organisation_id===(int)$payment->organisation_id&&$order->onboarding_details,409);
  $quote=json_decode($order->package_quote,true,512,JSON_THROW_ON_ERROR);
  $site=Website::where('organisation_id',$payment->organisation_id)->lockForUpdate()->sole();
  $lic=Licence::where('organisation_id',$payment->organisation_id)->lockForUpdate()->sole();
  $contract=DB::table('hosting_contracts')->where('publisher_site_id',$site->id)->lockForUpdate()->first();
  abort_unless(config('commercial.self_service_wildcard_ready')&&PlatformDomains::managed($site->domain)&&$site->domain_verified_at&&!$site->remote_server_id&&!$site->active&&$lic->status==='suspended'&&(int)$lic->plan_id===$quote['plan_id']&&$contract&&$contract->next_bill_on===null&&(int)$contract->hosting_package_id===$quote['hosting']['id']&&(int)$contract->monthly_price_pence===$quote['hosting']['monthly_pence']&&$contract->billing_interval===$quote['hosting']['interval']&&$payment->amount_minor===$quote['software_amount_minor']+$quote['hosting']['first_period_pence'],409,'Paid package requires manual review.');
  $start=now('UTC')->startOfDay();$end=$quote['software_period']==='annual'?$start->copy()->addYearNoOverflow():$start->copy()->addMonthNoOverflow();
  DB::table('hosting_invoices')->insert(['hosting_contract_id'=>$contract->id,'period_start'=>$start->toDateString(),'period_end'=>$end->toDateString(),'amount_pence'=>$quote['hosting']['first_period_pence'],'state'=>'paid','payment_reference'=>$payment->stripe_payment,'paid_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  DB::table('hosting_contracts')->where('id',$contract->id)->update(['next_bill_on'=>$end->toDateString(),'updated_at'=>now()]);
  $lic->update(['status'=>'active','starts_at'=>now(),'ends_at'=>$end]);
  $site->update(['active'=>true]);
  DB::table('commercial_orders')->where('id',$order->id)->update(['status'=>'fulfilled','updated_at'=>now()]);
  app(CustomerNotices::class)->queue($order->customer_account_id,'package-ready:'.$order->id,'Your newsroom is ready','Your payment is confirmed. Your website: https://'.$site->domain.'. Sign in to your customer portal and open My services. A separate secure newsroom password setup email will follow.');
  app(CustomerNotices::class)->queue($order->customer_account_id,'owner-setup:'.$site->id,'Set your newsroom password','Secure newsroom password setup.');
 }
}
