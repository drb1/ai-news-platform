<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use App\Tenancy\PendingDomainProbe;
use App\Tenancy\PendingDomainTlsReadiness;
use App\Tenancy\PendingPublisherDomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PendingDomainTlsReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function pending(): array
    {
        config(['remote.mode' => false, 'lnn.publisher_base_domain' => 'platform.example.com',
            'lnn.platform_host' => 'admin.example.com', 'lnn.public_host' => 'public.example.com']);
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $site = Website::create([
            'organisation_id' => $org->id, 'name' => 'Publisher',
            'domain' => 'publisher.platform.example.com', 'active' => true, 'domain_verified_at' => now(),
        ]);
        $domains = app(PendingPublisherDomains::class);
        $pending = $domains->request($site->id, 'publisher.example.org');
        $domains->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        $resolver = fn ($name, $type) => match ($type) {
            DNS_TXT => [['txt' => 'news-platform='.$pending->verification_token]],
            DNS_A => [['ip' => '8.8.8.8']],
            DNS_AAAA => [],
        };
        return [$site, $pending, $resolver, app(PendingDomainProbe::class)->proof($pending->hostname)];
    }

    public function test_attestation_expires_and_never_changes_the_live_site(): void
    {
        [$site, $pending, $resolver, $proof] = $this->pending();
        $tls = app(PendingDomainTlsReadiness::class);
        $this->assertSame('TLS_PENDING', $tls->report($site->id, '8.8.8.8', $resolver)['tls_status']);
        $this->assertFalse($tls->record($site->id, '8.8.8.8', str_repeat('a', 64), $resolver));
        $this->assertTrue($tls->record($site->id, '8.8.8.8', $proof, $resolver));
        $this->assertSame('TLS_READY', $tls->report($site->id, '8.8.8.8', $resolver)['tls_status']);
        $this->travel(11)->minutes();
        $this->assertSame('TLS_STALE', $tls->report($site->id, '8.8.8.8', $resolver)['tls_status']);
        $this->assertSame('publisher.platform.example.com', $site->fresh()->domain);
        $this->assertTrue($site->fresh()->active);
    }

    public function test_dns_failure_and_ownership_recheck_invalidate_readiness(): void
    {
        [$site, $pending, $resolver, $proof] = $this->pending();
        $tls = app(PendingDomainTlsReadiness::class);
        $this->assertTrue($tls->record($site->id, '8.8.8.8', $proof, $resolver));
        $this->assertSame('DNS_NOT_READY', $tls->report($site->id, '8.8.8.8', fn () => [])['tls_status']);
        app(PendingPublisherDomains::class)->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        $this->assertSame('TLS_PENDING', $tls->report($site->id, '8.8.8.8', $resolver)['tls_status']);
        $this->assertTrue($tls->record($site->id, '8.8.8.8', $proof, $resolver));
        $this->assertTrue($tls->clear($site->id));
        $this->assertNull(DB::table('pending_publisher_domains')->where('id', $pending->id)->value('tls_verified_at'));
        app(PendingPublisherDomains::class)->cancel($site->id);
        $this->assertFalse($tls->record($site->id, '8.8.8.8', $proof, $resolver));
    }
}
