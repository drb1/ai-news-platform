<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use App\Tenancy\PendingPublisherDomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PendingPublisherDomainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'remote.mode' => false,
            'lnn.publisher_base_domain' => 'platform-news.example.com',
            'lnn.public_host' => 'public-news.example.com',
            'lnn.platform_host' => 'admin-news.example.com',
        ]);
    }

    private function site(string $slug): Website
    {
        $org = Organisation::create(['name' => $slug, 'slug' => $slug]);
        return Website::create([
            'organisation_id' => $org->id,
            'name' => $slug,
            'domain' => $slug.'.platform-news.example.com',
            'active' => true,
            'domain_verified_at' => now(),
        ]);
    }

    public function test_pending_request_and_txt_verification_preserve_live_domain(): void
    {
        $site = $this->site('first');
        $service = app(PendingPublisherDomains::class);
        $pending = $service->request($site->id, '  New-Publisher.example.org ');
        $this->assertSame('new-publisher.example.org', $pending->hostname);
        $this->assertSame($pending->verification_token, $service->request($site->id, $pending->hostname)->verification_token);
        $this->assertFalse($service->verify($site->id, fn () => [['txt' => 'wrong']]));
        $this->assertTrue($service->verify($site->id, function ($name) use ($pending) {
            $this->assertSame('_news-platform.new-publisher.example.org.', $name);
            return [['txt' => 'news-platform='.$pending->verification_token]];
        }));
        $this->assertNotNull(DB::table('pending_publisher_domains')->where('website_id', $site->id)->value('ownership_verified_at'));
        $this->assertSame('first.platform-news.example.com', $site->fresh()->domain);
        $this->assertTrue($site->fresh()->active);
        $this->assertTrue($service->cancel($site->id));
        $this->assertDatabaseMissing('pending_publisher_domains', ['website_id' => $site->id]);
        $this->assertTrue($site->fresh()->active);
    }

    public function test_reserved_platform_namespace_and_ip_are_rejected(): void
    {
        foreach (['admin-news.example.com', 'other.platform-news.example.com', '127.0.0.1', 'https://example.org', 'host.local'] as $host) {
            $this->assertFalse(PendingPublisherDomains::validExternalHost($host), $host);
        }
        $this->assertTrue(PendingPublisherDomains::validExternalHost('publisher.example.org'));
    }

    public function test_two_publishers_cannot_claim_the_same_pending_domain(): void
    {
        $service = app(PendingPublisherDomains::class);
        $first = $this->site('first');
        $second = $this->site('second');
        $service->request($first->id, 'publisher.example.org');
        $this->expectException(ValidationException::class);
        $service->request($second->id, 'publisher.example.org');
    }

    public function test_expired_or_stale_challenge_cannot_be_verified(): void
    {
        $site = $this->site('first');
        $service = app(PendingPublisherDomains::class);
        $pending = $service->request($site->id, 'publisher.example.org');
        DB::table('pending_publisher_domains')->where('id', $pending->id)->update(['expires_at' => now()->subMinute()]);
        $this->assertFalse($service->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]));
        $this->assertNull(DB::table('pending_publisher_domains')->where('id', $pending->id)->value('ownership_verified_at'));
        $this->assertTrue($site->fresh()->active);
    }

    public function test_relocation_requires_explicit_cancellation_of_pending_domain(): void
    {
        $site = $this->site('first');
        $service = app(PendingPublisherDomains::class);
        $pending = $service->request($site->id, 'publisher.example.org');
        $site->update(['active' => false]);

        try {
            app(\App\Hosting\TenantRelocation::class)->export($site->domain, sys_get_temp_dir());
            $this->fail('Relocation must reject an unresolved domain request.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Cancel pending_publisher_domains requests before relocation', $e->getMessage());
        }

        $this->assertDatabaseHas('pending_publisher_domains', [
            'website_id' => $site->id,
            'hostname' => $pending->hostname,
        ]);
        $this->assertTrue($service->cancel($site->id));
        $this->assertDatabaseMissing('pending_publisher_domains', ['website_id' => $site->id]);
    }

}
