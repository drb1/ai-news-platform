<?php
namespace Tests\Feature;
use App\Billing\StripeCheckout;
use App\Commercial\{CustomerNotices,PublisherPackageQuote,SelfServicePublisher};
use App\Hosting\StoragePolicy;
use App\Models\{CustomerAccount,Licence,Plan,PlanPrice,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SelfServicePublisherTest extends TestCase{
 use RefreshDatabase;
 public function test_signup_alerts_are_unique_and_do_not_require_another_notification_table():void{
  config(['commercial.signup_alert_email'=>'operator@example.com','commercial.telegram_enabled'=>true,'remote.mode'=>false]);
  $a=CustomerAccount::create(['name'=>'New reader','email'=>'customer@example.com','password'=>'unique-long-password']);
  $service=app(CustomerNotices::class);
  $service->signup($a);$service->signup($a);
  $this->assertSame(2,DB::table('commercial_notifications')->where('customer_account_id',$a->id)->where('event_key','like','operator:%')->count());
 }
 public function test_package_is_inactive_until_verified_payment_and_first_hosting_term_is_not_billed_twice():void{
  config(['remote.mode'=>false,'commercial.self_service_enabled'=>true,'commercial.self_service_wildcard_ready'=>true,'lnn.publisher_base_domain'=>'publish.example.com','lnn.platform_host'=>'admin.example.com','lnn.public_host'=>'www.example.com','billing.webhook_secret'=>'whsec_fixture']);
  $stripe=new class extends StripeCheckout{public function packageLiveEnabled():bool{return true;}public function gatewaySettlementEnabled():bool{return true;}};
  $this->app->instance(StripeCheckout::class,$stripe);
  $plan=Plan::create(['code'=>'self-service-fixture','name'=>'Software with AI','features'=>['cms','ai.translation'],'included_ai_daily'=>['translation'=>10],'website_limit'=>1,'editor_limit'=>5,'active'=>true]);
  $price=PlanPrice::create(['plan_id'=>$plan->id,'currency'=>'GBP','period'=>'monthly','amount_minor'=>3900]);
  $package=DB::table('hosting_packages')->insertGetId(['name'=>'Local fixture','price_pence'=>2000,'storage_policy'=>StoragePolicy::encode(['storage_type'=>'local','local_allowance_gib'=>5,'cloud_allowance_gib'=>0]),'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $quote=PublisherPackageQuote::build($price->id,$package,'monthly');
  $details=SelfServicePublisher::details(['publisher_name'=>'New Publisher','publisher_slug'=>'new-publisher']);
  $customer=CustomerAccount::create(['name'=>'New Owner','email'=>'owner@example.com','password'=>'unique-long-password']);
  $id=DB::table('commercial_orders')->insertGetId(['customer_account_id'=>$customer->id,'reference'=>(string)Str::uuid(),'status'=>'requested','package_quote'=>json_encode($quote),'onboarding_details'=>json_encode($details),'created_at'=>now(),'updated_at'=>now()]);
  $site=null;$written=null;
  $payment=DB::transaction(fn()=>app(SelfServicePublisher::class)->prepare($customer,$id,$quote,$details,null,$site,$written));
  $site=Website::where('organisation_id',$payment->organisation_id)->sole();
  $lic=Licence::where('organisation_id',$payment->organisation_id)->sole();
  $this->assertFalse($site->active);$this->assertFalse($lic->isActive());
  $this->assertSame(5900,$payment->amount_minor);
  $this->assertSame(0,DB::table('hosting_invoices')->count());
  $payment->update(['stripe_session'=>'cs_live_fixture']);
  $session=['id'=>'cs_live_fixture','client_reference_id'=>$payment->reference,'metadata'=>['order_reference'=>$payment->reference],'payment_status'=>'paid','mode'=>'payment','livemode'=>true,'amount_total'=>5900,'currency'=>'gbp','payment_intent'=>'pi_fixture'];
  $body=json_encode(['type'=>'checkout.session.completed','livemode'=>true,'data'=>['object'=>$session]],JSON_THROW_ON_ERROR);$time=time();
  $request=Request::create('/platform-admin/stripe/webhook','POST',[],[],[],['HTTP_STRIPE_SIGNATURE'=>'t='.$time.',v1='.hash_hmac('sha256',$time.'.'.$body,'whsec_fixture')],$body);
  $stripe->webhook($request);$stripe->webhook($request);
  $this->assertSame('paid',$payment->fresh()->status);
  $this->assertTrue($site->fresh()->active);$this->assertTrue($lic->fresh()->isActive());
  $this->assertSame('fulfilled',DB::table('commercial_orders')->where('id',$id)->value('status'));
  $this->assertSame(1,DB::table('hosting_invoices')->where('state','paid')->where('amount_pence',2000)->count());
  $this->assertSame(2,DB::table('commercial_notifications')->where('customer_account_id',$customer->id)->count());
  // A fulfilled combined package is excluded from independent hosting billing.
  config(['billing.package_renewal_enabled'=>true]);
  $this->travelTo($lic->fresh()->ends_at->copy()->addHour());
  $this->assertSame(0,app(\App\Hosting\HostingBilling::class)->issueDue());
  $this->assertSame(1,DB::table('hosting_invoices')->count());
  $commercial=DB::table('commercial_orders')->where('id',$id)->first();
  $terms=app(\App\Commercial\PackageRenewal::class)->offer($commercial);
  $this->assertNotNull($terms);
  $this->assertSame(5900,$terms['total']);
  // Settlement is exercised separately from checkout creation and agreement acceptance.
  $renewal=\App\Models\BillingOrder::create(['reference'=>(string)Str::uuid(),'organisation_id'=>$payment->organisation_id,'commercial_order_id'=>$id,'user_id'=>$payment->user_id,'plan_id'=>$plan->id,'purpose'=>'publisher_renewal','period'=>'monthly','currency'=>'GBP','amount_minor'=>5900,'renewal_terms'=>$terms,'status'=>'pending','stripe_session'=>'cs_live_renewal_fixture','test_mode'=>false]);
  $session['id']=$renewal->stripe_session;$session['client_reference_id']=$renewal->reference;$session['metadata']['order_reference']=$renewal->reference;$session['payment_intent']='pi_renewal_fixture';
  $body=json_encode(['type'=>'checkout.session.completed','livemode'=>true,'data'=>['object'=>$session]],JSON_THROW_ON_ERROR);$time=time();
  $request=Request::create('/platform-admin/stripe/webhook','POST',[],[],[],['HTTP_STRIPE_SIGNATURE'=>'t='.$time.',v1='.hash_hmac('sha256',$time.'.'.$body,'whsec_fixture')],$body);
  $stripe->webhook($request);$stripe->webhook($request);
  $this->assertSame('paid',$renewal->fresh()->status);
  $this->assertSame($terms['end'],$lic->fresh()->ends_at->utc()->toDateString());
  $this->assertSame($terms['end'],DB::table('hosting_contracts')->where('id',$terms['contract_id'])->value('next_bill_on'));
  $this->assertSame(2,DB::table('hosting_invoices')->where('state','paid')->count());
  $this->assertSame(1,Licence::where('organisation_id',$payment->organisation_id)->count());
  $this->assertSame(1,Website::where('organisation_id',$payment->organisation_id)->count());
  // Existing mandate table is used; a failed intent remains blocked for review.
  $this->travelTo($lic->fresh()->ends_at->copy()->addHour());
  $terms=app(\App\Commercial\PackageRenewal::class)->offer($commercial);
  $this->assertNotNull($terms);
  $mandateReference=(string)Str::uuid();
  $mandate=DB::table('hosting_autopay_mandates')->insertGetId(['customer_account_id'=>$customer->id,'kind'=>'package','service_id'=>$id,'reference'=>$mandateReference,'test_mode'=>false,'amount_pence'=>5900,'interval'=>'monthly','first_period'=>$terms['start'],'state'=>'active','consented_at'=>now(),'stripe_customer'=>'cus_fixture','stripe_method'=>'pm_fixture','created_at'=>now(),'updated_at'=>now()]);
  $auto=\App\Models\BillingOrder::create(['reference'=>(string)Str::uuid(),'organisation_id'=>$payment->organisation_id,'commercial_order_id'=>$id,'hosting_autopay_mandate_id'=>$mandate,'user_id'=>$payment->user_id,'plan_id'=>$plan->id,'purpose'=>'publisher_renewal','period'=>'monthly','currency'=>'GBP','amount_minor'=>5900,'renewal_terms'=>$terms,'status'=>'pending','test_mode'=>false]);
  $pi=['id'=>'pi_auto_fixture','livemode'=>true,'metadata'=>['order_reference'=>$auto->reference,'package_autopay'=>$mandateReference],'customer'=>'cus_fixture','payment_method'=>'pm_fixture','amount'=>5900,'currency'=>'gbp','status'=>'requires_action','amount_received'=>0];
  \Illuminate\Support\Facades\Http::fake(['https://api.stripe.com/v1/payment_intents/pi_auto_fixture'=>\Illuminate\Support\Facades\Http::response($pi)]);
  $service=app(\App\Commercial\PackageAutopay::class);
  $this->assertSame('review',$service->reconcile($auto,'pi_auto_fixture'));
  $this->assertSame($terms['start'],$lic->fresh()->ends_at->utc()->toDateString());
  $this->assertSame(2,DB::table('hosting_invoices')->count());
  $pi['status']='succeeded';$pi['amount_received']=5900;
  \Illuminate\Support\Facades\Http::fake(['https://api.stripe.com/v1/payment_intents/pi_auto_fixture'=>\Illuminate\Support\Facades\Http::response($pi)]);
  $this->assertSame('paid',$service->reconcile($auto,'pi_auto_fixture'));
  $this->assertSame('paid',$service->reconcile($auto,'pi_auto_fixture'));
  $this->assertSame($terms['end'],$lic->fresh()->ends_at->utc()->toDateString());
  $this->assertSame(3,DB::table('hosting_invoices')->count());
  \App\Hosting\HostingAutopay::invalidateCustomer($customer->id);
  $this->assertSame('revoked',DB::table('hosting_autopay_mandates')->where('id',$mandate)->value('state'));
  // Exercise the remaining lifecycle using the existing package and payment ledger.
  $originalEnv=app()->environment();
  app()->instance('env','production');
  try{
   config(['lnn.deployment_role'=>'production','billing.subscription_lifecycle_enabled'=>true,'billing.subscription_grace_days'=>7,'billing.subscription_reminder_days'=>'7,3,0']);
   $due=$lic->fresh()->ends_at->copy();
   $this->travelTo($due->copy()->subDays(7)->addHour());
   $life=app(\App\Commercial\SubscriptionLifecycle::class);
   $life->tick();$life->tick();
   $this->assertSame(1,DB::table('commercial_notifications')->where('event_key','renewal-reminder:'.$id.':'.$due->utc()->toDateString().':7')->count());
   $this->assertNotNull($lic->fresh()->billing_grace_until);
   DB::transaction(fn()=>$life->action($customer,$id,'cancel'));
   $this->assertNull($lic->fresh()->billing_grace_until);
   $this->assertNull(app(\App\Commercial\PackageRenewal::class)->offer(DB::table('commercial_orders')->where('id',$id)->first()));
   DB::transaction(fn()=>$life->action($customer,$id,'resume'));
   $newPlan=Plan::create(['code'=>'annual-fixture','name'=>'Annual software','features'=>['cms'],'website_limit'=>1,'editor_limit'=>5,'active'=>true]);
   $newPrice=PlanPrice::create(['plan_id'=>$newPlan->id,'currency'=>'GBP','period'=>'annual','amount_minor'=>19000]);
   DB::transaction(fn()=>$life->action($customer,$id,'change',$newPrice->id,43000));
   $this->assertSame($plan->id,$lic->fresh()->plan_id);
   $this->assertNull(app(\App\Commercial\PackageRenewal::class)->offer(DB::table('commercial_orders')->where('id',$id)->first()));
   $this->travelTo($due->copy()->addDay());$life->tick();
   $this->assertTrue($lic->fresh()->isActive());
   $this->travelTo($due->copy()->addDays(8));$life->tick();
   $this->assertSame('suspended',$lic->fresh()->status);$this->assertFalse($site->fresh()->active);
   $commercial=DB::table('commercial_orders')->where('id',$id)->first();
   $terms=app(\App\Commercial\PackageRenewal::class)->offer($commercial);
   $this->assertNotNull($terms);$this->assertSame('annual',$terms['period']);$this->assertSame(43000,$terms['total']);
   $renew=\App\Models\BillingOrder::create(['reference'=>(string)Str::uuid(),'organisation_id'=>$payment->organisation_id,'commercial_order_id'=>$id,'user_id'=>$payment->user_id,'plan_id'=>$newPlan->id,'purpose'=>'publisher_renewal','period'=>'annual','currency'=>'GBP','amount_minor'=>43000,'renewal_terms'=>$terms,'status'=>'pending','stripe_session'=>'cs_live_grace_fixture','test_mode'=>false]);
   $session['id']=$renew->stripe_session;$session['client_reference_id']=$renew->reference;$session['metadata']['order_reference']=$renew->reference;$session['payment_intent']='pi_grace_fixture';$session['amount_total']=43000;
   $body=json_encode(['type'=>'checkout.session.completed','livemode'=>true,'data'=>['object'=>$session]],JSON_THROW_ON_ERROR);$time=time();
   $request=Request::create('/platform-admin/stripe/webhook','POST',[],[],[],['HTTP_STRIPE_SIGNATURE'=>'t='.$time.',v1='.hash_hmac('sha256',$time.'.'.$body,'whsec_fixture')],$body);
   $stripe->webhook($request);$stripe->webhook($request);
   $this->assertSame('paid',$renew->fresh()->status);$this->assertTrue($site->fresh()->active);$this->assertTrue($lic->fresh()->isActive());
   $this->assertSame($newPlan->id,$lic->fresh()->plan_id);$this->assertSame('disabled',$lic->fresh()->ai_mode);
   $this->assertSame('annual',DB::table('hosting_contracts')->where('id',$terms['contract_id'])->value('billing_interval'));
   $this->assertSame(4,DB::table('hosting_invoices')->where('state','paid')->count());
   $statement=DB::transaction(fn()=>app(\App\Commercial\SubscriptionDocuments::class)->packageStatement($customer->id,$renew->id));
   $this->assertSame(43000,$statement->amount_pence);
   $financial=app(\App\Commercial\CommercialFinancialReport::class)->monthly(now('UTC')->format('Y-m'),1000);
   $this->assertGreaterThanOrEqual(43000,$financial['packages']);
   $this->assertSame(0,$financial['shared']); // do not count paid package hosting again
  }finally{app()->instance('env',$originalEnv);$this->travelBack();}

 }
}
