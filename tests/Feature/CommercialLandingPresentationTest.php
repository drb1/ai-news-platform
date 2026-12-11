<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CommercialLandingPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_shows_active_catalogue_and_respects_registration_setting(): void
    {
        $this->seed();
        config(['lnn.public_host'=>'platform.example.test','lnn.platform_host'=>'admin.example.test','lnn.force_https'=>true,'remote.mode'=>false,'commercial.registration_enabled'=>false]);
        DB::table('commercial_products')->insert([
            ['name'=>'Example publishing package','kind'=>'cms','description'=>'Example licence','amount_pence'=>2499,'interval'=>'monthly','active'=>true,'created_at'=>now(),'updated_at'=>now()],
            ['name'=>'Hidden internal package','kind'=>'cms','description'=>'Inactive','amount_pence'=>9900,'interval'=>'annual','active'=>false,'created_at'=>now(),'updated_at'=>now()],
        ]);
        $this->get('https://platform.example.test/')
            ->assertOk()
            ->assertSee('One newsroom.')
            ->assertSee('Product illustration')
            ->assertSee('Example publishing package')
            ->assertSee('£24.99')
            ->assertDontSee('Hidden internal package')
            ->assertSee('https://admin.example.test/platform-admin/customer/login')
            ->assertDontSee('https://admin.example.test/platform-admin/customer/register');
    }

    public function test_empty_catalogue_has_enquiry_options_not_invented_prices(): void
    {
        $this->seed();
        config(['lnn.public_host'=>'platform.example.test','remote.mode'=>false]);
        DB::table('commercial_products')->update(['active'=>false]);
        $this->get('http://platform.example.test/')
            ->assertOk()
            ->assertSee('Request a quote')
            ->assertSee('Publishing licence')
            ->assertSee('Discuss a migration');
    }

    public function test_enquiry_keeps_existing_form_contract(): void
    {
        $this->seed();
        config(['lnn.public_host'=>'platform.example.test','remote.mode'=>false,'reader.captcha_enabled'=>false]);
        $this->get('http://platform.example.test/apply')->assertOk()
            ->assertSee('Publisher enquiry')
            ->assertSee('name="publisher"',false)
            ->assertSee('name="website_url"',false)
            ->assertSee('name="consent"',false)
            ->assertSee('No automatic payment');
    }

    public function test_software_plans_group_prices_and_hide_private_agreements(): void
    {
        $this->seed();
        config(['lnn.public_host'=>'platform.example.test','remote.mode'=>false,'reader.captcha_enabled'=>false]);
        $plans=[];
        foreach ([
            ['grouped-public-test','Grouped publishing test',true],
            ['private-custom-grouped-test','Private negotiated test',true],
            ['retired-grouped-test','Retired publishing test',false],
        ] as [$code,$name,$active]) {
            $plan=\App\Models\Plan::create(['code'=>$code,'name'=>$name,'active'=>$active,'features'=>['cms','ai.translation'],'website_limit'=>2,'editor_limit'=>5]);
            $plans[]=$plan;
            foreach ([['GBP','monthly',1500],['GBP','annual',15000],['NPR','lifetime',2500000]] as [$currency,$period,$amount]) {
                \App\Models\PlanPrice::create(['plan_id'=>$plan->id,'currency'=>$currency,'period'=>$period,'amount_minor'=>$amount]);
            }
        }
        $public=$plans[0];
        $groups=\App\Commercial\PublicPlanCatalogue::groups();
        $group=$groups->first(fn($g)=>$g['plan']->id===$public->id);
        $this->assertNotNull($group);
        $this->assertCount(2,$group['currencies']);
        $this->assertCount(2,$group['currencies']->get('GBP'));
        $this->assertNull($groups->first(fn($g)=>$g['plan']->id===$plans[1]->id));
        $this->assertNull($groups->first(fn($g)=>$g['plan']->id===$plans[2]->id));
        $this->get('http://platform.example.test/')->assertOk()
            ->assertSee('data-public-plan="'.$public->id.'"',false)
            ->assertSee('GBP 15.00')->assertSee('GBP 150.00')->assertSee('NPR 25,000.00')
            ->assertDontSee('Private negotiated test')->assertDontSee('Retired publishing test');
        $this->get('http://platform.example.test/apply?plan='.$public->id)->assertOk()
            ->assertSee('Interested in publishing plan: Grouped publishing test')
            ->assertDontSee('Private negotiated test');
    }
}
