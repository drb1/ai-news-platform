<?php
namespace Tests\Feature;
use App\Models\{CustomerAccount,User,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class CommercialPortalTest extends TestCase{
 use RefreshDatabase;
 public function test_customer_portal_scopes_statements_orders_and_support():void{
  $this->seed();$site=Website::firstOrFail();$a=CustomerAccount::create(['name'=>'Alice','email'=>'alice@example.test','password'=>'example-password-1']);$b=CustomerAccount::create(['name'=>'Bob','email'=>'bob@example.test','password'=>'example-password-2']);
  DB::table('customer_organisations')->insert(['customer_account_id'=>$a->id,'organisation_id'=>$site->organisation_id]);
  $c=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$site->id,'monthly_price_pence'=>1500,'created_at'=>now(),'updated_at'=>now()]);
  $i=DB::table('hosting_invoices')->insertGetId(['hosting_contract_id'=>$c,'period_start'=>'2026-12-01','period_end'=>'2027-01-01','amount_pence'=>1500,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
  $base='http://localhost/platform-admin/customer';
  $this->actingAs($a,'customer')->withSession(['customer_version'=>0])->get($base)->assertOk()->assertSee($site->name);
  $this->get($base.'/statements/shared/'.$i)->assertOk();
  $this->get($base.'/statements/shared/'.$i.'?download=1')->assertOk()->assertHeader('Content-Disposition','attachment; filename="hosting-statement-shared-'.$i.'.html"');
  $this->post($base.'/tickets',['subject'=>'Private ticket','kind'=>'support','body'=>'Private message'])->assertRedirect();
  $ticket=DB::table('customer_tickets')->value('id');$this->get($base.'/tickets/'.$ticket)->assertOk()->assertSee('Private message');
  $p=DB::table('commercial_products')->insertGetId(['name'=>'Test VPS','kind'=>'vps','description'=>'Example','amount_pence'=>999,'interval'=>'monthly','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $this->post($base.'/cart',['product'=>$p,'quantity'=>2])->assertRedirect();$this->get($base.'/orders')->assertOk();$nonce=session('customer_order_nonce');
  $this->post($base.'/orders',['nonce'=>$nonce,'confirmed'=>1])->assertRedirect();
  $this->assertDatabaseHas('commercial_order_items',['commercial_product_id'=>$p,'unit_pence'=>999,'quantity'=>2]);
  $this->actingAs($b,'customer')->withSession(['customer_version'=>0])->get($base.'/statements/shared/'.$i)->assertNotFound();
  $this->get($base.'/statements/shared/'.$i.'?download=1')->assertNotFound();
  $this->get($base.'/tickets/'.$ticket)->assertNotFound();$this->post($base.'/tickets/'.$ticket,['body'=>'Unauthorised'])->assertNotFound();
  $this->get($base.'/orders')->assertOk()->assertDontSee('Test VPS');
  $this->get('http://localhost/platform-admin/commercial/customers')->assertRedirect();
 }
 public function test_operator_invites_and_customer_uses_one_time_code():void{
  $admin=User::create(['name'=>'Operator','email'=>'operator-commercial@example.test','password'=>'example-password-1','role'=>'platform_admin']);
  $this->actingAs($admin,'platform')->post('http://localhost/platform-admin/commercial/customers',['name'=>'Client','email'=>'client@example.test'])->assertRedirect();
  $code=session('customer_setup_code');$this->assertNotEmpty($code);
  $this->post('http://localhost/platform-admin/customer/setup',['code'=>$code,'password'=>'long-example-password','password_confirmation'=>'long-example-password'])->assertRedirect();
  $this->assertDatabaseHas('customer_accounts',['email'=>'client@example.test','setup_hash'=>null]);
  $this->post('http://localhost/platform-admin/customer/setup',['code'=>$code,'password'=>'another-long-password','password_confirmation'=>'another-long-password'])->assertSessionHasErrors('code');
 }
}
