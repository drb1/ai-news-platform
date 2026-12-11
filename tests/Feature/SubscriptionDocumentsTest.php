<?php
namespace Tests\Feature;
use App\Billing\StripeCheckout;
use App\Commercial\{PackageRenewal,PublisherPackageQuote,StatementPdf,SubscriptionDocuments};
use App\Models\{BillingOrder,CustomerAccount,Licence,Organisation,Plan,PlanPrice,User,Website};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\TestCase;

final class SubscriptionDocumentsTest extends TestCase{
 use RefreshDatabase;
 public function test_software_only_renewal_creates_no_hosting_and_partial_refund_note_is_immutable():void{
  config(['remote.mode'=>false,'billing.package_renewal_enabled'=>true]);
  $this->app->instance(StripeCheckout::class,new class extends StripeCheckout{
   public function packageLiveEnabled():bool{return true;}
   public function gatewaySettlementEnabled():bool{return true;}
  });
  $org=Organisation::create(['name'=>'Software fixture','slug'=>'software-fixture']);
  $site=Website::create(['organisation_id'=>$org->id,'name'=>'Software fixture','domain'=>'software.example.com','active'=>true,'domain_verified_at'=>now()]);
  $user=User::create(['name'=>'Test publisher owner','email'=>'software-owner@example.com','password'=>'fixture-password-only','role'=>'editor']);$site->members()->attach($user->id,['role'=>'owner']);
  $customer=CustomerAccount::create(['name'=>'Fixture','email'=>'software-customer@example.com','password'=>'long-unique-password']);
  DB::table('customer_organisations')->insert(['customer_account_id'=>$customer->id,'organisation_id'=>$org->id]);
  $plan=Plan::create(['code'=>'software-only-fixture','name'=>'Software only','features'=>['cms'],'website_limit'=>1,'editor_limit'=>5,'active'=>true]);
  $price=PlanPrice::create(['plan_id'=>$plan->id,'currency'=>'GBP','period'=>'monthly','amount_minor'=>1900]);
  $lic=Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>'subscription','status'=>'active','starts_at'=>now()->subMonth(),'ends_at'=>now()->addDay()->startOfDay(),'ai_mode'=>'disabled']);
  $id=DB::table('commercial_orders')->insertGetId(['customer_account_id'=>$customer->id,'reference'=>(string)Str::uuid(),'status'=>'fulfilled','provisioned_organisation_id'=>$org->id,'package_quote'=>json_encode(PublisherPackageQuote::build($price->id,null,null)),'onboarding_details'=>'{}','created_at'=>now(),'updated_at'=>now()]);
  $terms=app(PackageRenewal::class)->offer(DB::table('commercial_orders')->where('id',$id)->first());
  $this->assertNotNull($terms);$this->assertSame(0,$terms['hosting']);$this->assertNull($terms['contract_id']);
  $payment=BillingOrder::create(['reference'=>(string)Str::uuid(),'organisation_id'=>$org->id,'commercial_order_id'=>$id,'user_id'=>$user->id,'plan_id'=>$plan->id,'purpose'=>'publisher_renewal','period'=>'monthly','currency'=>'GBP','amount_minor'=>1900,'renewal_terms'=>$terms,'status'=>'pending','stripe_payment'=>'pi_software_fixture','paid_at'=>now(),'test_mode'=>false]);
  DB::transaction(function()use($org,$payment){Organisation::lockForUpdate()->findOrFail($org->id);app(PackageRenewal::class)->activate($payment);$payment->update(['status'=>'paid']);});
  $this->assertSame(0,DB::table('hosting_invoices')->count());
  $this->assertSame($terms['end'],$lic->fresh()->ends_at->utc()->toDateString());
  $docs=app(SubscriptionDocuments::class);
  $statement=DB::transaction(fn()=>$docs->packageStatement($customer->id,$payment->id));
  $doc=DB::table('commercial_invoice_documents')->insertGetId(['kind'=>'package','statement_id'=>$payment->id,'customer_account_id'=>$customer->id,'supplier_name'=>'Supplier','supplier_address'=>'Address','supplier_email'=>'supplier@example.com','customer_name'=>'Fixture','customer_address'=>'Billing address','issued_on'=>now('UTC')->toDateString(),'period_start'=>$statement->period_start,'period_end'=>$statement->period_end,'amount_pence'=>1900,'created_at'=>now()]);
  Http::fake(['https://api.stripe.com/v1/refunds/re_partial_fixture'=>Http::response(['id'=>'re_partial_fixture','payment_intent'=>'pi_software_fixture','currency'=>'gbp','status'=>'succeeded','amount'=>500])]);
  $credit=DB::transaction(fn()=>$docs->credit($customer->id,$doc,'re_partial_fixture'));
  $original=DB::table('commercial_invoice_documents')->where('id',$doc)->first();$note=DB::table('commercial_invoice_documents')->where('id',$credit)->first();
  $this->assertSame(1900,(int)$original->amount_pence);$this->assertSame(500,(int)$note->amount_pence);$this->assertSame('CN-',StatementPdf::invoicePrefix($note));
  $this->assertStringStartsWith('%PDF-1.4',app(StatementPdf::class)->invoice($note));
  $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
  DB::transaction(fn()=>$docs->credit($customer->id,$doc,'re_partial_fixture'));
 }
}
