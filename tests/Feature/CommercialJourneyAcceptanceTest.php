<?php
namespace Tests\Feature;

use App\Commercial\{CommercialReport,CustomerNotices};
use App\Hosting\{HostingBilling,VpsBilling};
use App\Models\{CustomerAccount,Organisation,Plan,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,DB,Http};
use Tests\TestCase;

final class CommercialJourneyAcceptanceTest extends TestCase{
 use RefreshDatabase;
 private const ADMIN='https://admin.example.test/platform-admin';
 private const CUSTOMER=self::ADMIN.'/customer';
 private const PUBLIC='https://platform.example.test';
 private const PASSWORD='acceptance-test-password-123';
 private function safeConfig():void{
  config(['lnn.public_host'=>'platform.example.test','lnn.platform_host'=>'admin.example.test','lnn.publisher_base_domain'=>'sites.example.test','lnn.platform_mfa_required'=>false,'reader.captcha_enabled'=>false,'mail.default'=>'array','remote.mode'=>false,'hosting.allow_provision'=>false,'hosting.stripe_live_enabled'=>false,'hosting.stripe_test_enabled'=>false,'hosting.autopay_live_enabled'=>false,'commercial.notifications_enabled'=>false]);
  Http::preventStrayRequests();
 }
 private function postOk(string $path,array $data):void{$this->post($path,$data)->assertRedirect()->assertSessionHasNoErrors();}
 private function adminLogin(User $admin):void{
  Auth::forgetGuards();Auth::shouldUse('web');
  $this->post(self::ADMIN.'/login',['email'=>$admin->email,'password'=>self::PASSWORD])->assertRedirect(self::ADMIN);
 }
 private function customerLogin(CustomerAccount $customer):void{
  Auth::forgetGuards();Auth::shouldUse('web');
  $this->post(self::CUSTOMER.'/login',['email'=>$customer->email,'password'=>self::PASSWORD])->assertRedirect(self::CUSTOMER);
 }
 public function test_complete_operator_customer_hosting_journey_from_empty_database():void{
  $this->safeConfig();
  $this->artisan('platform:initialize')->assertSuccessful();
  $this->assertDatabaseCount('websites',0);$this->assertDatabaseCount('customer_accounts',0);
  $admin=User::create(['name'=>'Acceptance operator','email'=>'journey-operator@example.test','password'=>self::PASSWORD,'role'=>'platform_admin']);
  $this->adminLogin($admin);
  foreach(['/commercial/customers','/commercial/terms','/commercial/business','/commercial/invoices','/hosting','/hosting/commercial','/hosting/operations','/organisations','/plans','/audit'] as $page)$this->get(self::ADMIN.$page)->assertOk()->assertHeader('X-Frame-Options','DENY');
  // Create a real publisher via the same endpoint used by the superadmin.
  $this->postOk(self::ADMIN.'/organisations',['name'=>'Acceptance News','slug'=>'acceptance-news','plan_id'=>Plan::where('code','essential')->where('active',true)->sole()->id,'kind'=>'lifetime']);
  $org=Organisation::where('slug','acceptance-news')->firstOrFail();$site=$org->websites()->firstOrFail();
  $this->get('https://'.$site->domain.'/')->assertNotFound();
  $this->postOk(self::ADMIN.'/organisations/'.$org->id.'/sites/'.$site->id.'/status',['active'=>1,'verified'=>1]);
  $this->get('https://'.$site->domain.'/')->assertOk();
  $this->postOk(self::ADMIN.'/commercial/products',['name'=>'Acceptance hosting','kind'=>'managed','description'=>'Test order request only','amount_pence'=>1499,'interval'=>'monthly']);
  $product=DB::table('commercial_products')->value('id');
  $this->get(self::PUBLIC.'/')->assertOk()->assertSee('Acceptance hosting')->assertSee('14.99');
  $this->postOk(self::ADMIN.'/commercial/terms',['version'=>'acceptance-v1','body'=>'Synthetic acceptance terms only.','sla_basis_points'=>9990,'confirmed'=>1]);
  $term=DB::table('commercial_agreements')->value('id');
  $this->postOk(self::ADMIN.'/commercial/promotions',['code'=>'JOURNEY10','percent'=>10,'kind'=>'managed','max_uses'=>1,'starts_at'=>now()->subHour()->toDateTimeString(),'ends_at'=>now()->addHour()->toDateTimeString()]);
  $this->postOk(self::ADMIN.'/commercial/customers',['name'=>'Acceptance buyer','email'=>'journey-buyer@example.test']);
  $code=session('customer_setup_code');$this->assertNotEmpty($code);
  $buyer=CustomerAccount::where('email','journey-buyer@example.test')->firstOrFail();
  $other=CustomerAccount::create(['name'=>'Unrelated customer','email'=>'journey-other@example.test','password'=>self::PASSWORD]);
  $this->postOk(self::ADMIN.'/commercial/customers/'.$buyer->id.'/link',['kind'=>'organisation','target'=>$org->id,'confirmed'=>1]);
  $this->post(self::ADMIN.'/commercial/customers/'.$other->id.'/link',['kind'=>'organisation','target'=>$org->id,'confirmed'=>1])->assertStatus(409);
  $this->postOk(self::ADMIN.'/hosting/pools',['name'=>'Acceptance pool','provider'=>'Manual test','cpu'=>8,'ram_mib'=>16384,'disk_gib'=>200,'ipv4'=>2,'monthly_cost_pence'=>699]);
  $pool=DB::table('hosting_pools')->value('id');$allocation=['label'=>'Acceptance VPS','kind'=>'resale','state'=>'confirmed','provider_reference'=>'synthetic-vps-id','cpu'=>2,'ram_mib'=>4096,'disk_gib'=>50,'ipv4'=>1,'monthly_price_pence'=>999];
  $this->postOk(self::ADMIN.'/hosting/pools/'.$pool.'/allocations',$allocation);
  $vps=DB::table('hosting_allocations')->value('id');
  $this->postOk(self::ADMIN.'/commercial/customers/'.$buyer->id.'/link',['kind'=>'allocation','target'=>$vps,'confirmed'=>1]);
  $this->postOk(self::ADMIN.'/hosting/packages',['name'=>'Acceptance monthly','price_pence'=>1499,'storage_warning_gib'=>10,'storage_type'=>'local','local_allowance_gib'=>10,'enforce_storage'=>true]);
  $today=now('UTC')->toDateString();
    $package=DB::table('hosting_packages')->where('name','Acceptance monthly')->sole();
  $schedule=['package_id'=>$package->id,'billing_interval'=>'monthly','next_bill_on'=>$today];
  // Changing storage policy on an active publisher must remain blocked.
  $this->post(self::ADMIN.'/hosting/schedule/'.$site->id,$schedule)->assertSessionHasErrors('package_id');
  $this->postOk(self::ADMIN.'/organisations/'.$org->id.'/sites/'.$site->id.'/status',['active'=>0]);
  $this->postOk(self::ADMIN.'/hosting/schedule/'.$site->id,$schedule);
  $this->postOk(self::ADMIN.'/organisations/'.$org->id.'/sites/'.$site->id.'/status',['active'=>1,'verified'=>1]);
  $this->postOk(self::ADMIN.'/hosting/vps/'.$vps.'/schedule',['billing_interval'=>'monthly','next_bill_on'=>$today]);
  $this->assertSame(1,app(HostingBilling::class)->issueDue());$this->assertSame(0,app(HostingBilling::class)->issueDue());
  $this->assertSame(1,app(VpsBilling::class)->issueDue());$this->assertSame(0,app(VpsBilling::class)->issueDue());
  $shared=DB::table('hosting_invoices')->value('id');$dedicated=DB::table('hosting_vps_invoices')->value('id');
  $this->assertSame(2498,app(CommercialReport::class)->read()['outstanding']);
  // Actual invited-account setup and login; no actingAs shortcut for this journey.
  $this->postOk(self::ADMIN.'/logout',[]);
  $this->postOk(self::CUSTOMER.'/setup',['code'=>$code,'password'=>self::PASSWORD,'password_confirmation'=>self::PASSWORD]);
  $this->customerLogin($buyer);
  $this->get(self::CUSTOMER)->assertOk()->assertSee('Acceptance News')->assertSee('Acceptance VPS');
  foreach(['/catalogue','/orders','/agreements','/notifications','/invoices','/tickets','/autopay','/mfa'] as $page)$this->get(self::CUSTOMER.$page)->assertOk();
  $this->get(self::ADMIN.'/commercial/customers')->assertRedirect();
  $this->postOk(self::CUSTOMER.'/agreements',['agreement'=>$term,'confirmed'=>1]);
  $this->postOk(self::CUSTOMER.'/cart',['product'=>$product,'quantity'=>1]);
  $this->postOk(self::CUSTOMER.'/promotion',['code'=>'JOURNEY10']);
  $this->get(self::CUSTOMER.'/orders')->assertOk()->assertSee('JOURNEY10');
  $this->postOk(self::CUSTOMER.'/orders',['nonce'=>session('customer_order_nonce'),'confirmed'=>1]);
  $order=DB::table('commercial_orders')->value('id');
  $this->assertDatabaseHas('commercial_order_items',['commercial_order_id'=>$order,'unit_pence'=>1499,'discount_pence'=>149]);
  $this->postOk(self::CUSTOMER.'/tickets',['subject'=>'Acceptance private request','body'=>'Private service request','kind'=>'upgrade','allocation'=>$vps]);
  $ticket=DB::table('customer_tickets')->value('id');
  $this->get(self::CUSTOMER.'/statements/shared/'.$shared.'?pdf=1')->assertOk()->assertHeader('Content-Type','application/pdf');
  $this->get(self::CUSTOMER.'/statements/vps/'.$dedicated)->assertOk();
  $this->postOk(self::CUSTOMER.'/logout',[]);
  $this->adminLogin($admin);
  $this->get(self::ADMIN.'/commercial/orders/'.$order)->assertOk();
  $this->post(self::ADMIN.'/commercial/orders/'.$order,['status'=>'fulfilled','note'=>'Must approve first','confirmed'=>1])->assertStatus(409);
  $this->postOk(self::ADMIN.'/commercial/orders/'.$order,['status'=>'approved','note'=>'Synthetic order review','confirmed'=>1]);
  $this->postOk(self::ADMIN.'/commercial/orders/'.$order,['status'=>'fulfilled','note'=>'Synthetic fulfilment record only','confirmed'=>1]);
  $this->get(self::ADMIN.'/commercial/tickets/'.$ticket)->assertOk()->assertSee('Private service request');
  $this->postOk(self::ADMIN.'/commercial/tickets/'.$ticket,['body'=>'Synthetic support response','status'=>'closed']);
  $this->postOk(self::ADMIN.'/commercial/incidents',['customer_account_id'=>$buyer->id,'service'=>'Acceptance VPS','started_at'=>now()->subHour()->toDateTimeString(),'description'=>'Synthetic private incident']);
  $incident=DB::table('commercial_sla_incidents')->value('id');
  $this->postOk(self::ADMIN.'/commercial/incidents/'.$incident.'/close',['ended_at'=>now()->subMinute()->toDateTimeString()]);
  config(['commercial.non_vat_invoices_enabled'=>true,'commercial.legal_name'=>'Synthetic supplier','commercial.legal_address'=>'Test address','commercial.contact_email'=>'billing@example.test']);
  $this->postOk(self::ADMIN.'/commercial/invoices',['kind'=>'shared','statement'=>$shared,'customer'=>$buyer->id,'customer_name'=>'Synthetic buyer','customer_address'=>'Test address','confirmed'=>1]);
  $document=DB::table('commercial_invoice_documents')->value('id');
  $this->postOk(self::ADMIN.'/hosting/invoices/'.$shared.'/paid',['reference'=>'synthetic-bank-reference','confirmed'=>1]);
  $this->assertSame(1499,app(CommercialReport::class)->read()['cash']);
  $this->assertSame(999,app(CommercialReport::class)->read()['outstanding']);
  $this->assertDatabaseCount('hosting_payment_attempts',0);$this->assertDatabaseCount('hosting_provision_requests',0);
  $this->assertDatabaseCount('commercial_notifications',6);
  config(['commercial.notifications_enabled'=>true]);
  $this->assertSame(6,app(CustomerNotices::class)->deliver());
  $this->assertSame(0,app(CustomerNotices::class)->deliver());
  $this->assertSame(6,DB::table('commercial_notifications')->where('state','sent')->count());
  $this->postOk(self::ADMIN.'/logout',[]);
  $this->customerLogin($buyer->fresh());
  $this->get(self::CUSTOMER.'/orders')->assertOk()->assertSee('fulfilled');
  $this->get(self::CUSTOMER.'/tickets/'.$ticket)->assertOk()->assertSee('Synthetic support response');
  $this->post(self::CUSTOMER.'/tickets/'.$ticket,['body'=>'Cannot reopen closed ticket'])->assertStatus(409);
  $this->get(self::CUSTOMER.'/agreements')->assertOk()->assertSee('Synthetic private incident');
  $this->get(self::CUSTOMER.'/invoices/'.$document.'/pdf')->assertOk()->assertHeader('Content-Type','application/pdf');
  $this->get(self::CUSTOMER.'/notifications')->assertOk()->assertSee('New invoice');
  $this->postOk(self::CUSTOMER.'/logout',[]);
  $this->customerLogin($other);
  foreach(['/statements/shared/'.$shared,'/statements/vps/'.$dedicated,'/invoices/'.$document.'/pdf','/tickets/'.$ticket] as $page)$this->get(self::CUSTOMER.$page)->assertNotFound();
  $this->get(self::CUSTOMER.'/agreements')->assertOk()->assertDontSee('Synthetic private incident');
  $this->get(self::CUSTOMER.'/notifications')->assertOk()->assertDontSee('New invoice');
  $this->get(self::CUSTOMER.'/orders')->assertOk()->assertDontSee('Acceptance hosting');
  Http::assertNothingSent();
 }
}
