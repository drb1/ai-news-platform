<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use App\Tenancy\DomainCutoverPreflight;
use App\Tenancy\PendingDomainProbe;
use App\Tenancy\PendingDomainTlsReadiness;
use App\Tenancy\PendingPublisherDomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DomainCutoverPreflightTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_requires_fresh_tls_and_never_activates_domain(): void
    {
        config(['remote.mode' => false, 'lnn.publisher_base_domain' => 'platform.example.com',
            'lnn.platform_host' => 'admin.example.com', 'lnn.public_host' => 'public.example.com']);
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $site = Website::create(['organisation_id' => $org->id, 'name' => 'Publisher',
            'domain' => 'publisher.platform.example.com', 'active' => true, 'domain_verified_at' => now()]);
        $preflight = app(DomainCutoverPreflight::class);
        $this->assertSame('NO_PENDING_REQUEST', $preflight->report($site->id, '8.8.8.8')['status']);
        $domains = app(PendingPublisherDomains::class);
        $pending = $domains->request($site->id, 'publisher.example.org');
        $domains->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        $resolver = fn ($name, $type) => match ($type) {
            DNS_TXT => [['txt' => 'news-platform='.$pending->verification_token]],
            DNS_A => [['ip' => '8.8.8.8']],
            DNS_AAAA => [],
        };
        $this->assertSame('DNS_OR_TLS_NOT_READY', $preflight->report($site->id, '8.8.8.8', $resolver)['status']);
        $proof = app(PendingDomainProbe::class)->proof($pending->hostname);
        $this->assertTrue(app(PendingDomainTlsReadiness::class)->record($site->id, '8.8.8.8', $proof, $resolver));
        $report = $preflight->report($site->id, '8.8.8.8', $resolver);
        $this->assertSame('PREFLIGHT_READY', $report['status']);
        $this->assertFalse($report['activation_enabled']);
        $this->assertSame('publisher.platform.example.com', $site->fresh()->domain);
        $this->assertTrue($site->fresh()->active);
        $this->assertDatabaseCount('publisher_domain_aliases', 0);
        $this->travel(11)->minutes();
        $this->assertSame('DNS_OR_TLS_NOT_READY', $preflight->report($site->id, '8.8.8.8', $resolver)['status']);
    }
}
