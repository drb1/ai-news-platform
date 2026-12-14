<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PreviousDomainRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): Website
    {
        config([
            'remote.mode' => false,
            'lnn.publisher_base_domain' => 'platform.example.com',
            'lnn.public_host' => 'public.example.com',
            'lnn.platform_host' => 'admin.example.com',
        ]);
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $site = Website::create(['organisation_id' => $org->id, 'name' => 'Publisher',
            'domain' => 'publisher.example.org', 'active' => true, 'domain_verified_at' => now()]);
        DB::table('publisher_domain_aliases')->insert([
            'website_id' => $site->id, 'hostname' => 'old.platform.example.com',
            'canonical_hostname' => $site->domain, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $site;
    }

    public function test_old_public_links_redirect_without_forwarding_private_requests(): void
    {
        $this->fixture();
        $old = 'https://old.platform.example.com';
        $new = 'https://publisher.example.org';
        $this->get($old.'/news/story?edition=en')->assertStatus(302)
            ->assertRedirect($new.'/news/story?edition=en');
        $this->get($old.'/en/archives/123')->assertRedirect($new.'/en/archives/123');
        $this->get($old.'/newsroom')->assertNotFound();
        $this->get($old.'/reader/auth/google/callback?code=test')->assertNotFound();
        $this->get($old.'/reset-password/token')->assertNotFound();
        $this->post($old.'/news/story/share')->assertNotFound();
    }

    public function test_inactive_or_changed_destination_fails_closed(): void
    {
        $site = $this->fixture();
        $site->update(['active' => false]);
        $this->get('https://old.platform.example.com/')->assertNotFound();
        $site->update(['active' => true, 'domain' => 'other.example.org']);
        $this->get('https://old.platform.example.com/')->assertNotFound();
    }

    public function test_alias_is_reserved_against_normal_website_model_writes(): void
    {
        $site = $this->fixture();
        $this->expectException(ValidationException::class);
        Website::create(['organisation_id' => $site->organisation_id, 'name' => 'Other',
            'domain' => 'old.platform.example.com', 'active' => false]);
    }
}
