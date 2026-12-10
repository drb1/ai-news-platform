<?php
namespace Tests\Feature;

use App\Hosting\StoragePolicy;
use App\Models\{Plan,PlanPrice};
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PlatformCatalogueSeederTest extends TestCase{
 use RefreshDatabase;
 public function test_catalogue_seeds_exact_gbp_prices_and_retains_operator_changes():void{
  config(['remote.mode'=>false]);
  $this->seed(PlatformSeeder::class);
  $essential=Plan::where('code','essential')->firstOrFail();
  $pro=Plan::where('code','professional')->firstOrFail();
  $this->assertEquals(5,$essential->editor_limit);$this->assertEquals(10,$pro->editor_limit);
  $this->assertEquals(1,$essential->website_limit);$this->assertEquals(1,$pro->website_limit);
  $this->assertSame(['cms','ai.summary','ai.translation'],$essential->features);
  foreach([[$essential,['monthly'=>999,'annual'=>9900,'lifetime'=>30000]],[$pro,['monthly'=>1999,'annual'=>19900,'lifetime'=>50000]]] as [$plan,$prices]){
   foreach($prices as $period=>$amount)$this->assertDatabaseHas('plan_prices',['plan_id'=>$plan->id,'currency'=>'GBP','period'=>$period,'amount_minor'=>$amount]);
  }
  $package=DB::table('hosting_packages')->where('name','Professional')->first();
  $this->assertEquals(499,$package->price_pence);
  $this->assertSame(15,StoragePolicy::decode($package->storage_policy)['local_gib']);
  $cloud=DB::table('hosting_packages')->where('name','Cloud Professional')->first();
  $this->assertFalse((bool)$cloud->active);
  $this->assertSame(50,StoragePolicy::decode($cloud->storage_policy)['cloud_gib']);
  PlanPrice::where('plan_id',$essential->id)->where('period','monthly')->update(['amount_minor'=>1234]);
  $pro->update(['active'=>false]);
  DB::table('hosting_packages')->where('id',$package->id)->update(['price_pence'=>699,'storage_policy'=>null]);
  $plans=Plan::count();$prices=PlanPrice::count();$packages=DB::table('hosting_packages')->count();
  $this->seed(PlatformSeeder::class);
  $this->assertSame($plans,Plan::count());$this->assertSame($prices,PlanPrice::count());$this->assertSame($packages,DB::table('hosting_packages')->count());
  $this->assertDatabaseHas('plan_prices',['plan_id'=>$essential->id,'currency'=>'GBP','period'=>'monthly','amount_minor'=>1234]);
  $this->assertFalse($pro->fresh()->active);
  $this->assertDatabaseHas('hosting_packages',['id'=>$package->id,'price_pence'=>699,'storage_policy'=>null]);
 }
 public function test_remote_initialization_does_not_seed_commercial_catalogue():void{
  config(['remote.mode'=>true]);$this->seed(PlatformSeeder::class);
  $this->assertDatabaseMissing('plans',['code'=>'essential']);
  $this->assertDatabaseCount('hosting_packages',0);
 }
}
