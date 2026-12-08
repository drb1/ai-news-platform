<?php
namespace Tests\Feature;

use App\Models\{GlobalAiSetting,User};
use App\Services\GlobalAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalAiSettingsValidationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $prices): array
    {
        return [
            'enabled' => '1',
            'openai_model' => 'gpt-5-mini',
            'image_model' => 'gpt-image-2.5-flare',
            'speech_region' => 'norwayeast',
            'speech_voice' => 'ne-NP-HemkalaNeural',
            'speech_voice_en' => 'en-GB-SoniaNeural',
            'max_output_tokens' => '12000',
            'operation_prices_minor' => $prices,
        ];
    }

    public function test_global_settings_accept_browser_price_array_and_save_integer_values(): void
    {
        $admin = User::create(['name'=>'Operator','email'=>'ai-operator@example.test','password'=>'long-test-password','role'=>'platform_admin']);
        $this->actingAs($admin, 'platform');
        $prices = array_fill_keys(GlobalAi::KINDS, '0');
        $prices['translation'] = '5';
        $this->post('http://localhost/platform-admin/ai-services', $this->payload($prices))
            ->assertRedirect()->assertSessionHasNoErrors();
        $settings = GlobalAiSetting::findOrFail(1)->settings;
        $this->assertSame(5, $settings['operation_prices_minor']['translation']);
        $this->assertSame(0, $settings['operation_prices_minor']['editor']);
        $this->assertCount(count(GlobalAi::KINDS), $settings['operation_prices_minor']);
    }

    public function test_invalid_price_values_and_unknown_operations_are_rejected(): void
    {
        $admin = User::create(['name'=>'Operator','email'=>'ai-operator@example.test','password'=>'long-test-password','role'=>'platform_admin']);
        $this->actingAs($admin, 'platform');
        $this->post('http://localhost/platform-admin/ai-services', $this->payload(['translation'=>'1.5']))
            ->assertSessionHasErrors('operation_prices_minor.translation');
        $this->post('http://localhost/platform-admin/ai-services', $this->payload(['unknown'=>'5']))
            ->assertSessionHasErrors('operation_prices_minor');
        $this->assertNull(GlobalAiSetting::find(1));
    }
}
