<?php
namespace Tests\Feature;

use App\Commercial\LaunchCatalogue;
use App\Models\{GlobalAiSetting,Plan,PlanPrice};
use Database\Seeders\CommercialCatalogueV2Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PlatformMarketingPageTest extends TestCase
{
    use RefreshDatabase;

    private function configure():void
    {
        config(['remote.mode'=>false,'lnn.public_host'=>'marketing.example.test','lnn.platform_host'=>'admin.example.test','lnn.deployment_role'=>'staging','commercial.registration_enabled'=>false]);
    }

    public function test_public_marketing_renders_only_active_catalogue_and_public_ai_rates():void
    {
        $this->configure();
        app(CommercialCatalogueV2Seeder::class)->run(true,true);
        $record=GlobalAiSetting::findOrFail(1);
        $settings=$record->settings;
        $settings['enabled']=true;
        $settings['openai_key']='not-a-public-credential';
        $record->settings=$settings;
        $record->save();
        $private=Plan::create(['code'=>'private-custom-marketing-test','name'=>'Private negotiated offer','active'=>true,'features'=>['cms'],'website_limit'=>1,'editor_limit'=>1]);
        PlanPrice::create(['plan_id'=>$private->id,'currency'=>'GBP','period'=>'monthly','amount_minor'=>42]);
        $response=$this->get('http://marketing.example.test/');
        $response->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertSee('One newsroom.')->assertSee('AI Studio')->assertSee('Managed shared hosting')
            ->assertSee('Software-only publishing plans')->assertSee('100 credits = £1')
            ->assertSee('£9.50')->assertSee('£95.00')->assertSee('£19.50')->assertSee('£39.50')
            ->assertSee('NPR 999.00')->assertSee('NPR 9,995.00')
            ->assertSee('data-price-market="GBP"',false)->assertSee('data-price-period="annual"',false)
            ->assertSee('Historical batch translation / article')
            ->assertDontSee('not-a-public-credential')->assertDontSee('Private negotiated offer')
            ->assertSee('/js/platform-marketing.js?v=1');
        $this->get('http://marketing.example.test/apply?bundle=professional&market=NPR&period=annual')
            ->assertOk()->assertSee('Professional · NPR 19,995.00 / year')
            ->assertSee('Interested in managed publishing: Professional / NPR / annual');
        // Admin routes must never become exposed on the public marketing domain.
        $this->get('http://marketing.example.test/platform-admin/login')->assertNotFound();
    }

    public function test_unseeded_catalogue_does_not_invent_prices_or_active_ai():void
    {
        $this->configure();
        app(CommercialCatalogueV2Seeder::class)->run();
        $this->get('http://marketing.example.test/')
            ->assertOk()->assertSee('Request a quote')->assertDontSee('£9.50')
            ->assertDontSee('data-managed-tier="starter"',false)
            ->assertSee('AI service availability and current rates will be confirmed');
    }
}
