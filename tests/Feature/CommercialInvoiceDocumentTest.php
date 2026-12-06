<?php
namespace Tests\Feature;
use App\Models\{CustomerAccount,User,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class CommercialInvoiceDocumentTest extends TestCase{
 use RefreshDatabase;
 public function test_invoice_issuance_is_gated_owned_and_immutable():void{
  $this->seed();$site=Website::firstOrFail();
  $a=CustomerAccount::create(['name'=>'Buyer','email'=>'buyer-invoice@example.test','password'=>'long-password-example']);
  $b=CustomerAccount::create(['name'=>'Other','email'=>'other-invoice@example.test','password'=>'long-password-example']);
  DB::table('customer_organisations')->insert(['customer_account_id'=>$a->id,'organisation_id'=>$site->organisation_id]);
  $c=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$site->id,'monthly_price_pence'=>1500,'created_at'=>now(),'updated_at'=>now()]);
  $i=DB::table('hosting_invoices')->insertGetId(['hosting_contract_id'=>$c,'period_start'=>'2026-12-01','period_end'=>'2027-01-01','amount_pence'=>1500,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
  $admin=User::create(['name'=>'Operator','email'=>'invoice-admin@example.test','password'=>'long-password-example','role'=>'platform_admin']);$this->actingAs($admin,'platform');
  $url='http://localhost/platform-admin/commercial/invoices';$d=['kind'=>'shared','statement'=>$i,'customer'=>$a->id,'customer_name'=>'Buyer Ltd','customer_address'=>'Test billing address','confirmed'=>1];
  config(['commercial.non_vat_invoices_enabled'=>false]);$this->post($url,$d)->assertForbidden();
  config(['commercial.non_vat_invoices_enabled'=>true,'commercial.legal_name'=>'Example Supplier','commercial.legal_address'=>'Test supplier address','commercial.contact_email'=>'billing@example.test']);
  $this->post($url,array_replace($d,['customer'=>$b->id]))->assertNotFound();
  $this->post($url,$d)->assertRedirect();$this->post($url,$d)->assertStatus(409);
  $id=DB::table('commercial_invoice_documents')->value('id');$this->assertDatabaseHas('commercial_invoice_documents',['id'=>$id,'supplier_name'=>'Example Supplier','amount_pence'=>1500,'customer_account_id'=>$a->id]);
  config(['commercial.legal_name'=>'New supplier']);
  $pdf='http://localhost/platform-admin/customer/invoices/'.$id.'/pdf';
  $this->actingAs($a,'customer')->get($pdf)->assertOk()->assertHeader('Content-Type','application/pdf')->assertSee('Example Supplier',false)->assertDontSee('New supplier',false);
  $this->actingAs($b,'customer')->get($pdf)->assertNotFound();
 }
}
