<?php
namespace Tests\Feature;

use App\Commercial\{LaunchCatalogue,PublicPlanCatalogue,PublisherPackageQuote};
use App\Models\{GlobalAiSetting,Licence,Organisation,Plan,PlanPrice};
use App\Services\GlobalAi;
use Database\Seeders\CommercialCatalogueV2Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class CommercialCatalogueV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_preview_and_draft_seed_preserve_existing_terms_and_are_repeatable():void
    {
        config(['remote.mode'=>false]);
        $legacy=Plan::create(['code'=>'legacy-customer-plan','name'=>'Legacy','features'=>['cms'],'website_limit'=>1,'editor_limit'=>7,'active'=>true]);
        $price=PlanPrice::create(['plan_id'=>$legacy->id,'currency'=>'GBP','period'=>'monthly','amount_minor'=>987]);
        $org=Organisation::create(['slug'=>'legacy-publisher','name'=>'Legacy Publisher']);
        $lic=Licence::create(['organisation_id'=>$org->id,'plan_id'=>$legacy->id,'kind'=>'subscription','status'=>'active','starts_at'=>now()->subDay(),'ends_at'=>now()->addMonth(),'ai_mode'=>'disabled']);
        $this->artisan('platform:seed-commercial-v2')->assertExitCode(0);
        $this->assertSame(0,Plan::where('code','like',LaunchCatalogue::PREFIX.'%')->count());
        $this->artisan('platform:seed-commercial-v2',['--execute'=>true])->assertExitCode(0);
        $this->artisan('platform:seed-commercial-v2',['--execute'=>true])->assertExitCode(0);
        $this->assertSame(6,Plan::where('code','like',LaunchCatalogue::PREFIX.'%')->count());
        $this->assertSame(0,Plan::where('code','like',LaunchCatalogue::PREFIX.'%')->where('active',true)->count());
        $this->assertCount(0,LaunchCatalogue::bundles());
        $this->assertSame(987,(int)$price->fresh()->amount_minor);
        $this->assertSame($legacy->id,$lic->fresh()->plan_id);
        $this->assertTrue($legacy->fresh()->active);
        $this->assertCount(1,PublicPlanCatalogue::groups()->filter(fn($g)=>$g['plan']->id===$legacy->id));
        $this->assertDatabaseCount('global_ai_settings',0);
    }

    public function test_published_bundle_totals_and_quote_enforcement():void
    {
        config(['remote.mode'=>false]);
        app(CommercialCatalogueV2Seeder::class)->run(true);
        $bundles=LaunchCatalogue::bundles();
        $this->assertCount(3,$bundles);
        $this->assertSame([1900,3900,7900],$bundles->pluck('monthly')->all());
        $this->assertSame([19000,39000,79000],$bundles->pluck('annual')->all());
        $this->assertSame([5,20,50],$bundles->pluck('storage')->all());
        $this->assertSame([3,10,25],$bundles->map(fn($b)=>(int)$b['plan']->editor_limit)->all());
        foreach($bundles as $bundle){
            foreach(['monthly','annual'] as $period){
                $quote=PublisherPackageQuote::build($bundle['prices'][$period]->id,$bundle['hosting']->id,$period);
                $this->assertSame($bundle[$period],$quote['software_amount_minor']+$quote['hosting']['first_period_pence']);
                $this->assertSame('GBP',$quote['currency']);
            }
            $this->assertNull(PlanPrice::where('plan_id',$bundle['plan']->id)->where('period','lifetime')->first());
        }
        $this->assertCount(3,PublicPlanCatalogue::groups());
        $starter=$bundles->first();
        $this->expectException(HttpExceptionInterface::class);
        PublisherPackageQuote::build($starter['prices']['annual']->id,$bundles->last()['hosting']->id,'annual');
    }

    public function test_explicit_rates_preserve_provider_settings_and_do_not_credit_wallets():void
    {
        config(['remote.mode'=>false]);
        $record=new GlobalAiSetting;
        $record->settings=['enabled'=>false,'openai_model'=>'custom-model','openai_key'=>'test-only-provider-key','operation_prices_minor'=>['translation'=>99]];
        $record->save();
        app(CommercialCatalogueV2Seeder::class)->run();
        $this->assertSame(99,app(GlobalAi::class)->value('operation_prices_minor')['translation']);
        app(CommercialCatalogueV2Seeder::class)->run(false,true);
        $settings=app(GlobalAi::class)->settings();
        $this->assertSame('custom-model',$settings['openai_model']);
        $this->assertSame('test-only-provider-key',$settings['openai_key']);
        $this->assertFalse($settings['enabled']);
        $this->assertEquals(LaunchCatalogue::RATES,$settings['operation_prices_minor']);
        $this->assertSame(LaunchCatalogue::TOPUPS,$settings['topup_amounts_minor']);
        $this->assertSame(2,$settings['historical_translation_price_minor']);
        $this->assertDatabaseCount('gateway_credit_entries',0);
    }
}
