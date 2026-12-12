<?php
namespace Tests\Feature;
use App\Commercial\PublisherPackageQuote;
use App\Models\{Plan,PlanPrice};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class PublisherPackageQuoteTest extends TestCase{
 use RefreshDatabase;
 public function test_four_packages_are_combinations_not_duplicate_products():void{
  $this->assertSame('Software',PublisherPackageQuote::name(false,false));
  $this->assertSame('Software + Hosting',PublisherPackageQuote::name(true,false));
  $this->assertSame('Software + AI',PublisherPackageQuote::name(false,true));
  $this->assertSame('All Services',PublisherPackageQuote::name(true,true));
 }
 public function test_quote_uses_current_catalogue_and_detects_price_changes():void{
  config(['remote.mode'=>false]);
  $plan=Plan::create(['code'=>'test-managed-ai','name'=>'Managed AI','features'=>['cms','ai.translation'],'included_ai_daily'=>['translation'=>10],'website_limit'=>1,'editor_limit'=>5,'active'=>true]);
  $price=PlanPrice::create(['plan_id'=>$plan->id,'currency'=>'GBP','period'=>'monthly','amount_minor'=>3900]);
  $hosting=DB::table('hosting_packages')->insertGetId(['name'=>'Test Hosting','price_pence'=>2000,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $quote=PublisherPackageQuote::build($price->id,$hosting,'annual');
  $this->assertSame('All Services',$quote['package']);
  $this->assertSame(3900,$quote['software_amount_minor']);
  $this->assertSame(24000,$quote['hosting']['first_period_pence']);
  $this->assertSame(['translation'=>10],$quote['included_ai_daily']);
  $this->assertSame($quote,PublisherPackageQuote::refresh($quote));
  $price->update(['amount_minor'=>4900]);
  $this->assertNotSame($quote,PublisherPackageQuote::refresh($quote));
 }
}
