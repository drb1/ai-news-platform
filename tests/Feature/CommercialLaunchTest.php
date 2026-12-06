<?php
namespace Tests\Feature;
use App\Commercial\{CustomerNotices,CommercialReport};
use App\Models\{CustomerAccount,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class CommercialLaunchTest extends TestCase{
 use RefreshDatabase;
 private const ROOT='http://localhost/platform-admin/customer';
 private function customer(string $email):CustomerAccount{return CustomerAccount::create(['name'=>'Client '.$email,'email'=>$email,'password'=>'long-test-password-123']);}
 public function test_agreement_and_promotion_snapshot_with_global_limit():void{
  $a=$this->customer('one@example.test');$b=$this->customer('two@example.test');
  $term=DB::table('commercial_agreements')->insertGetId(['version'=>'v1','body'=>'Reviewed agreement','published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  $promo=DB::table('commercial_promotions')->insertGetId(['code'=>'SAVE20','percent'=>20,'kind'=>'vps','max_uses'=>1,'starts_at'=>now()->subHour(),'ends_at'=>now()->addHour(),'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $product=DB::table('commercial_products')->insertGetId(['name'=>'VPS test','kind'=>'vps','description'=>'Example','amount_pence'=>1000,'interval'=>'monthly','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $this->actingAs($a,'customer')->post(self::ROOT.'/cart',['product'=>$product,'quantity'=>2])->assertRedirect();
  $this->post(self::ROOT.'/promotion',['code'=>'save20'])->assertRedirect();$this->get(self::ROOT.'/orders')->assertOk();$nonce=session('customer_order_nonce');
  $this->post(self::ROOT.'/orders',['nonce'=>$nonce,'confirmed'=>1])->assertStatus(422);
  $this->post(self::ROOT.'/agreements',['agreement'=>$term,'confirmed'=>1])->assertRedirect();
  $this->get(self::ROOT.'/orders')->assertOk();$this->post(self::ROOT.'/orders',['nonce'=>session('customer_order_nonce'),'confirmed'=>1])->assertRedirect();
  $this->assertDatabaseHas('commercial_orders',['commercial_agreement_id'=>$term,'commercial_promotion_id'=>$promo,'promotion_code'=>'SAVE20']);
  $this->assertDatabaseHas('commercial_order_items',['unit_pence'=>1000,'quantity'=>2,'discount_pence'=>400]);
  $this->actingAs($b,'customer')->post(self::ROOT.'/promotion',['code'=>'SAVE20'])->assertSessionHasErrors('code');
 }
 public function test_pdf_and_reseller_and_notices_remain_customer_scoped():void{
  $this->seed();$s=Website::firstOrFail();$a=$this->customer('owner@example.test');$b=$this->customer('buyer@example.test');$c=$this->customer('outsider@example.test');
  $r=DB::table('commercial_resellers')->insertGetId(['owner_customer_id'=>$a->id,'brand'=>'Test Brand','accent'=>'#123456','support_email'=>'support@example.test','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $b->forceFill(['commercial_reseller_id'=>$r])->save();
  DB::table('customer_organisations')->insert(['customer_account_id'=>$b->id,'organisation_id'=>$s->organisation_id]);
  $contract=DB::table('hosting_contracts')->insertGetId(['publisher_site_id'=>$s->id,'monthly_price_pence'=>1500,'created_at'=>now(),'updated_at'=>now()]);
  $i=DB::table('hosting_invoices')->insertGetId(['hosting_contract_id'=>$contract,'period_start'=>now()->startOfMonth()->toDateString(),'period_end'=>now()->startOfMonth()->addMonth()->toDateString(),'amount_pence'=>1500,'state'=>'open','created_at'=>now(),'updated_at'=>now()]);
  $notices=app(CustomerNotices::class);$notices->queue($b->id,'test:1','Private notice','Test message');$notices->queue($b->id,'test:1','Private notice','Test message');$this->assertDatabaseCount('commercial_notifications',1);
  $this->actingAs($b,'customer')->get(self::ROOT)->assertOk()->assertSee('Test Brand');
  $response=$this->get(self::ROOT.'/statements/shared/'.$i.'?pdf=1')->assertOk()->assertHeader('Content-Type','application/pdf');
  $this->assertStringStartsWith('%PDF-1.4',$response->getContent());$this->assertStringContainsString('GBP 15.00',$response->getContent());
  $this->get(self::ROOT.'/notifications')->assertOk()->assertSee('Private notice');
  $this->get(self::ROOT.'/reseller')->assertNotFound();
  $this->actingAs($a,'customer')->get(self::ROOT.'/reseller')->assertOk()->assertSee('Test Brand');
  $this->get(self::ROOT.'/statements/shared/'.$i.'?pdf=1')->assertNotFound();
  $this->actingAs($c,'customer')->get(self::ROOT)->assertOk()->assertDontSee('Test Brand');
  $this->get(self::ROOT.'/notifications')->assertOk()->assertDontSee('Private notice');
  $this->get(self::ROOT.'/reseller')->assertNotFound();
  config(['commercial.notifications_enabled'=>false]);$this->assertSame(0,$notices->deliver());
  $report=app(CommercialReport::class)->read();$this->assertSame(1500,$report['outstanding']);$this->assertSame(0,$report['cash']);
 }
 public function test_public_catalogue_contains_only_active_products():void{
  config(['lnn.public_host'=>'platform.example.test','lnn.platform_host'=>'admin.example.test']);
  foreach([['Public test VPS',true],['Hidden product',false]] as [$name,$active])DB::table('commercial_products')->insert(['name'=>$name,'kind'=>'vps','description'=>'Example','amount_pence'=>699,'interval'=>'monthly','active'=>$active,'created_at'=>now(),'updated_at'=>now()]);
  $this->get('https://platform.example.test/')->assertOk()->assertSee('Public test VPS')->assertSee('6.99')->assertDontSee('Hidden product');
 }
}
