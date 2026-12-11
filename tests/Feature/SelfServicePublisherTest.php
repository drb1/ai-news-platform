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
  $stripe=new class extends StripeCheckout{public function packageLiveEnabled():bool{return true;}};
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
  config(['commercial.package_renewals_enabled'=>true,'commercial.package_expiry_enforced'=>true,'commercial.package_grace_days'=>7]);
  $agreement=DB::table('commercial_agreements')->insertGetId(['version'=>'renewal-test','body'=>'Test terms','published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  DB::table('commercial_agreement_acceptances')->insert(['customer_account_id'=>$customer->id,'commercial_agreement_id'=>$agreement,'accepted_at'=>now()]);
  $due=$lic->fresh()->ends_at->copy()->utc();
  $this->travelTo($due->copy()->addDays(8));
  $renewals=app(\App\Commercial\PublisherRenewals::class);
  $this->assertSame(0,app(\App\Hosting\HostingBilling::class)->issueDue());
  $this->assertSame(1,$renewals->maintain());
  $this->assertFalse($site->fresh()->active);
  $this->assertSame(0,$renewals->maintain());
  $renewal=$renewals->reserve($customer->id,$customer->session_version,$id,5900,$due->toDateString());
  $this->assertSame('publisher_renewal',$renewal->purpose);
  $this->assertSame($due->toDateString(),$renewal->service_period_start);
  $renewal->update(['stripe_session'=>'cs_live_renewalfixture']);
  $this->assertSame($renewal->id,$renewals->reserve($customer->id,$customer->session_version,$id,5900,$due->toDateString())->id);
  $session=array_replace($session,['id'=>'cs_live_renewalfixture','client_reference_id'=>$renewal->reference,'metadata'=>['order_reference'=>$renewal->reference],'payment_intent'=>'pi_renewalfixture']);
  $body=json_encode(['type'=>'checkout.session.completed','livemode'=>true,'data'=>['object'=>$session]],JSON_THROW_ON_ERROR);$time=time();
  $request=Request::create('/platform-admin/stripe/webhook','POST',[],[],[],['HTTP_STRIPE_SIGNATURE'=>'t='.$time.',v1='.hash_hmac('sha256',$time.'.'.$body,'whsec_fixture')],$body);
  $stripe->webhook($request);$stripe->webhook($request);
  $this->assertSame('paid',$renewal->fresh()->status);
  $this->assertTrue($site->fresh()->active);
  $this->assertTrue($lic->fresh()->isActive());
  $this->assertSame($due->copy()->addMonthNoOverflow()->toDateString(),$lic->fresh()->ends_at->toDateString());
  $this->assertSame(2,DB::table('hosting_invoices')->where('state','paid')->where('amount_pence',2000)->count());
  $this->assertSame(0,app(\App\Hosting\HostingBilling::class)->issueDue());
  $this->travelBack();
 }
}
