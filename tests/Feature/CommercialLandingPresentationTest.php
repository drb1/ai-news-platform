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
}
