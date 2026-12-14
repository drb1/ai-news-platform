<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use App\Tenancy\PendingDomainProbe;
use App\Tenancy\PendingPublisherDomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PendingDomainProbeTest extends TestCase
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

    public function test_probe_is_bound_to_pending_hostname_and_never_exposes_content(): void
    {
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $site = Website::create([
            'organisation_id' => $org->id,
            'name' => 'Publisher',
            'domain' => 'publisher.platform-news.example.com',
            'active' => true,
            'domain_verified_at' => now(),
        ]);
        $host = 'publisher.example.org';
        $url = 'https://'.$host;
        $service = app(PendingPublisherDomains::class);
        $pending = $service->request($site->id, $host);
        $this->get($url.PendingDomainProbe::PATH)->assertNotFound();
        $service->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        $resolver = fn ($name, $type) => match ($type) {
            DNS_TXT => [['txt' => 'news-platform='.$pending->verification_token]],
            DNS_A => [['ip' => '8.8.8.8']],
            DNS_AAAA => [],
        };
        $plan = app(PendingDomainProbe::class)->plan($site->id, '8.8.8.8', $resolver);
        $this->assertSame('DNS_READY', $plan['status']);
        $this->assertStringNotContainsString($pending->verification_token, json_encode($plan));
        $this->get($url.PendingDomainProbe::PATH)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertContent($plan['expected_proof']);
        $this->get('https://other.example.org'.PendingDomainProbe::PATH)->assertNotFound();
        $this->get($url.'/')->assertNotFound();
        $this->get('https://'.$site->domain.PendingDomainProbe::PATH)->assertNotFound();
        $this->assertTrue($site->fresh()->active);
        $this->assertSame('publisher.platform-news.example.com', $site->fresh()->domain);

        DB::table('pending_publisher_domains')->where('id', $pending->id)->update(['expires_at' => now()->subMinute()]);
        $this->get($url.PendingDomainProbe::PATH)->assertNotFound();
        $service->cancel($site->id);
        $this->get($url.PendingDomainProbe::PATH)->assertNotFound();
    }
}
