<?php
namespace Tests\Feature;
use App\Hosting\{HostingAutopay,HostingPayments};
use App\Models\{CustomerAccount,User,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,DB,Http};
use Tests\TestCase;

final class CommercialSecurityAuditTest extends TestCase{
 use RefreshDatabase;
 private function admin():User{return User::create(['name'=>'Admin','email'=>'audit-admin@example.test','password'=>'audit-password-123','role'=>'platform_admin']);}
 private function customer():CustomerAccount{return CustomerAccount::create(['name'=>'Customer','email'=>'audit-customer@example.test','password'=>'audit-password-456']);}
 private function url(string $suffix=''):string{return 'http://localhost/platform-admin'.$suffix;}
 public function test_real_login_and_password_version_revocation_when_mfa_disabled():void{
  config(['lnn.platform_mfa_required'=>false,'reader.captcha_enabled'=>false]);$admin=$this->admin();
  $this->post($this->url('/login'),['email'=>$admin->email,'password'=>'audit-password-123'])->assertRedirect($this->url());
  $this->get($this->url())->assertOk()->assertHeader('X-Frame-Options','DENY')->assertHeader('Referrer-Policy','no-referrer');
  $admin->forceFill(['session_version'=>1])->save();Auth::forgetGuards();
  $this->get($this->url())->assertRedirect($this->url('/login'));
 }
 public function test_cart_confirmation_is_invalid_after_price_or_quantity_changes():void{
  $customer=$this->customer();$this->actingAs($customer,'customer');
  $p=DB::table('commercial_products')->insertGetId(['name'=>'Audit VPS','kind'=>'vps','description'=>'Test','amount_pence'=>1000,'interval'=>'monthly','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $this->post($this->url('/customer/cart'),['product'=>$p,'quantity'=>1])->assertRedirect();
  $this->get($this->url('/customer/orders'))->assertOk();$nonce=session('customer_order_nonce');
  DB::table('commercial_products')->where('id',$p)->update(['amount_pence'=>2000]);
  $this->post($this->url('/customer/orders'),['nonce'=>$nonce,'confirmed'=>1])->assertStatus(409);
  $this->assertDatabaseCount('commercial_orders',0);
  $this->get($this->url('/customer/orders'))->assertOk();$nonce=session('customer_order_nonce');
  $this->post($this->url('/customer/cart'),['product'=>$p,'quantity'=>2])->assertRedirect();
  $this->post($this->url('/customer/orders'),['nonce'=>$nonce,'confirmed'=>1])->assertStatus(409);
  $this->assertDatabaseCount('commercial_orders',0);
 }
 public function test_customer_stamp_cannot_be_reused_by_another_account():void{
  $customer=$this->customer();$other=CustomerAccount::create(['name'=>'Other','email'=>'audit-other@example.test','password'=>'audit-password-789']);
  $this->actingAs($other,'customer')->withSession(['customer_id'=>$customer->id,'customer_version'=>0]);
  $this->get($this->url('/customer'))->assertRedirect($this->url('/customer/login'));
 }
 private function billing():array{
  $this->seed();$site=Website::firstOrFail();$site->update(['active'=>true]);$a=$this->customer();
  DB::table('customer_organisations')->insert(['customer_account_id'=>$a->id,'organisation_id'=>$site->organisation_id]);
  $c=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$site->id,'monthly_price_pence'=>1500,'billing_interval'=>'monthly','next_bill_on'=>now('UTC')->addMonth()->toDateString(),'created_at'=>now(),'updated_at'=>now()]);
  $invoice=DB::table('hosting_invoices')->insertGetId(['hosting_contract_id'=>$c,'period_start'=>now('UTC')->toDateString(),'period_end'=>now('UTC')->addMonth()->toDateString(),'amount_pence'=>1500,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
  $m=DB::table('hosting_autopay_mandates')->insertGetId(['customer_account_id'=>$a->id,'kind'=>'shared','service_id'=>$c,'reference'=>(string)\Illuminate\Support\Str::uuid(),'test_mode'=>true,'amount_pence'=>1500,'interval'=>'monthly','first_period'=>now('UTC')->toDateString(),'state'=>'active','consented_at'=>now(),'stripe_customer'=>'cus_audit','stripe_method'=>'pm_audit','created_at'=>now(),'updated_at'=>now()]);
  return [$site,$a,$c,$invoice,$m];
 }
 public function test_billing_reschedule_revokes_authorisation_and_does_not_resume():void{
  [$site,$customer,$contract,$invoice,$m]=$this->billing();
  $this->actingAs($this->admin(),'platform');
  $date=now('UTC')->addMonths(2)->toDateString();
  $this->post($this->url('/hosting/schedule/'.$site->id),['price_pence'=>1500,'billing_interval'=>'monthly','next_bill_on'=>$date])->assertRedirect()->assertSessionHasNoErrors();
  $this->assertDatabaseHas('hosting_autopay_mandates',['id'=>$m,'state'=>'revoked']);
  $this->post($this->url('/hosting/schedule/'.$site->id),['price_pence'=>1500,'billing_interval'=>'monthly','next_bill_on'=>now('UTC')->addMonth()->toDateString()])->assertRedirect()->assertSessionHasNoErrors();
  $this->assertDatabaseHas('hosting_autopay_mandates',['id'=>$m,'state'=>'revoked']);
 }
 public function test_account_reset_revokes_recurring_authorisation():void{
  [$site,$customer,$contract,$invoice,$m]=$this->billing();$this->actingAs($this->admin(),'platform');
  $this->post($this->url('/commercial/customers/'.$customer->id.'/reset'),['confirmed'=>1])->assertRedirect();
  $this->assertDatabaseHas('hosting_autopay_mandates',['id'=>$m,'state'=>'revoked']);
  $this->assertNotNull($customer->fresh()->setup_hash);
 }
 public function test_foreign_or_stale_customer_checkout_is_rejected_before_stripe():void{
  [$site,$customer,$contract,$invoice,$m]=$this->billing();
  config(['hosting.stripe_secret'=>'sk_test_example','hosting.stripe_webhook_secret'=>'whsec_example','hosting.stripe_test_enabled'=>true,'hosting.stripe_live_enabled'=>false]);
  Http::fake();
  $other=CustomerAccount::create(['name'=>'Other','email'=>'billing-other@example.test','password'=>'audit-password-789']);
  $service=app(HostingPayments::class);
  foreach([[$other->id,0,404],[$customer->id,99,403]] as [$id,$version,$status]){
   try{$service->checkout('shared',$invoice,'https://localhost/platform-admin/customer',$id,$version);$this->fail('Unauthorised checkout');}
   catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame($status,$e->getStatusCode());}
  }
  Http::assertNothingSent();$this->assertDatabaseCount('hosting_payment_attempts',0);
 }
}
