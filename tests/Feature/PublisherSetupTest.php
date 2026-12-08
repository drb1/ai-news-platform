<?php
namespace Tests\Feature;
use App\Models\{User,Organisation,Plan,PlanPrice,RemoteServer};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PublisherSetupTest extends TestCase{
 use RefreshDatabase;
 private function operator():void{
  $this->actingAs(User::create(['name'=>'Setup operator','email'=>'setup-operator@example.test','password'=>'long-test-password','role'=>'platform_admin']),'platform');
  config(['remote.mode'=>false,'lnn.publisher_base_domain'=>'platform.example.test']);
 }
 private function plan():Plan{
  $p=Plan::create(['name'=>'Professional','code'=>'professional-setup','features'=>['cms','ai.summary'],'website_limit'=>1,'editor_limit'=>10,'active'=>true]);
  PlanPrice::create(['plan_id'=>$p->id,'currency'=>'GBP','period'=>'lifetime','amount_minor'=>29900]);
  PlanPrice::create(['plan_id'=>$p->id,'currency'=>'GBP','period'=>'monthly','amount_minor'=>1999]);
  return $p;
 }
 private function package():int{return DB::table('hosting_packages')->insertGetId(['name'=>'Business','price_pence'=>1999,'storage_warning_gib'=>24,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);}
 public function test_hosted_offer_creates_licence_and_hosting_contract_in_one_step():void{
  $this->operator();$plan=$this->plan();$package=$this->package();
  $url='http://localhost/platform-admin/organisations';
  $this->get($url)->assertOk()->assertSee('Software + hosting')->assertSee('Software only')->assertSee('Price summary');
  $this->post($url,['name'=>'Guided Publisher','plan_id'=>$plan->id,'offer_type'=>'managed_hosting','software_period'=>'lifetime','software_currency'=>'GBP','hosting_package_id'=>$package,'hosting_billing_interval'=>'monthly'])->assertRedirect();
  $org=Organisation::where('slug','guided-publisher')->sole();$site=$org->websites()->sole();
  $this->assertSame('guided-publisher.platform.example.test',$site->domain);
  $this->assertFalse($site->active);$this->assertSame($plan->id,$org->licence->plan_id);$this->assertSame('lifetime',$org->licence->kind);$this->assertNull($org->licence->ends_at);
  $this->assertDatabaseHas('hosting_contracts',['publisher_site_id'=>$site->id,'hosting_package_id'=>$package,'monthly_price_pence'=>1999,'next_bill_on'=>null]);
  $this->assertSame(24,$site->publisher_profile['storage_warning_gib']);
  $this->assertSame(29900,$site->publisher_profile['onboarding_offer']['software_amount_minor']);
  $this->assertSame(1999,$site->publisher_profile['onboarding_offer']['hosting_first_period_pence']);
  $this->assertDatabaseCount('hosting_invoices',0);$this->assertDatabaseCount('billing_orders',0);
  $this->get($url.'/'.$org->id)->assertOk()->assertSee('Original agreed package and catalogue price')->assertSee('£318.99');
 }
 public function test_software_only_has_no_hosting_contract_and_requires_own_server():void{
  $this->operator();$plan=$this->plan();
  $url='http://localhost/platform-admin/organisations';
  $payload=['name'=>'Independent Publisher','domain'=>'independent.example.test','plan_id'=>$plan->id,'offer_type'=>'software_only','software_period'=>'monthly','software_currency'=>'GBP'];
  $this->post($url,$payload)->assertSessionHasErrors('remote_server_id');
  $remote=RemoteServer::create(['name'=>'Customer server','installation_id'=>(string)Str::uuid(),'token_hash'=>hash('sha256','test-token')]);
  $this->post($url,$payload+['remote_server_id'=>$remote->id])->assertRedirect();
  $org=Organisation::where('slug','independent-publisher')->sole();$site=$org->websites()->sole();
  $this->assertSame($remote->id,$site->remote_server_id);
  $this->assertSame('subscription',$org->licence->kind);
  $this->assertSame(now()->addMonthNoOverflow()->toDateString(),$org->licence->ends_at->toDateString());
  $this->assertDatabaseMissing('hosting_contracts',['publisher_site_id'=>$site->id]);
  $this->assertSame(0,$site->publisher_profile['onboarding_offer']['hosting_first_period_pence']);
  $this->assertDatabaseCount('billing_orders',0);
 }
 public function test_missing_prices_and_invalid_hosting_combinations_are_rejected_atomically():void{
  $this->operator();$plan=$this->plan();$package=$this->package();
  $url='http://localhost/platform-admin/organisations';
  $payload=['name'=>'Invalid Publisher','plan_id'=>$plan->id,'offer_type'=>'managed_hosting','software_period'=>'annual','software_currency'=>'GBP','hosting_package_id'=>$package,'hosting_billing_interval'=>'annual'];
  $this->post($url,$payload)->assertSessionHasErrors('software_period');
  $this->post($url,array_replace($payload,['software_period'=>'lifetime','software_currency'=>'NPR']))->assertSessionHasErrors('software_currency');
  $this->post($url,array_replace($payload,['software_period'=>'lifetime','hosting_package_id'=>null]))->assertSessionHasErrors('hosting_package_id');
  $this->assertDatabaseMissing('organisations',['slug'=>'invalid-publisher']);
  $this->assertDatabaseCount('hosting_contracts',0);
 }

 public function test_custom_offer_is_private_and_uses_agreed_prices():void{
  $this->operator();
  $url='http://localhost/platform-admin/organisations';
  $payload=['name'=>'Custom News','plan_id'=>'custom','custom_name'=>'Custom newsroom','custom_website_limit'=>2,'custom_editor_limit'=>30,'custom_features'=>['cms','ai.translation'],'custom_software_price'=>'750.25','offer_type'=>'managed_hosting','software_period'=>'lifetime','software_currency'=>'GBP','hosting_package_id'=>'custom','custom_hosting_price'=>'35.50','custom_storage_warning'=>40,'hosting_billing_interval'=>'annual'];
  $this->post($url,$payload)->assertRedirect();
  $org=Organisation::where('slug','custom-news')->sole();$site=$org->websites()->sole();$plan=$org->licence->plan;
  $this->assertFalse($plan->active);$this->assertSame(30,(int)$plan->editor_limit);
  $this->assertSame(['cms','ai.translation'],$plan->features);
  $this->assertSame(75025,$site->publisher_profile['onboarding_offer']['software_amount_minor']);
  $this->assertSame(42600,$site->publisher_profile['onboarding_offer']['hosting_first_period_pence']);
  $this->assertDatabaseHas('hosting_contracts',['publisher_site_id'=>$site->id,'hosting_package_id'=>null,'monthly_price_pence'=>3550,'storage_warning_gib'=>40,'billing_interval'=>'annual','next_bill_on'=>null]);
  $this->assertDatabaseMissing('plan_prices',['plan_id'=>$plan->id]);
  $this->post('http://localhost/platform-admin/plans/'.$plan->id.'/status',['active'=>1])->assertForbidden();
  $this->assertDatabaseCount('billing_orders',0);
 }
 public function test_custom_paid_plan_cannot_be_zero_or_omit_cms():void{
  $this->operator();$package=$this->package();
  $payload=['name'=>'Bad Custom','plan_id'=>'custom','custom_name'=>'Custom','custom_website_limit'=>1,'custom_editor_limit'=>10,'custom_features'=>['cms'],'custom_software_price'=>'0','offer_type'=>'managed_hosting','software_period'=>'lifetime','software_currency'=>'GBP','hosting_package_id'=>$package,'hosting_billing_interval'=>'monthly'];
  $url='http://localhost/platform-admin/organisations';
  $this->post($url,$payload)->assertSessionHasErrors('custom_software_price');
  $this->post($url,array_replace($payload,['custom_software_price'=>'500','custom_features'=>['ai.summary']]))->assertSessionHasErrors('custom_features');
  $this->assertDatabaseCount('plans',0);
 }
}
