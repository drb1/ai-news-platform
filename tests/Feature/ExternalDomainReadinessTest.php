<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use App\Tenancy\ExternalDomainReadiness;
use App\Tenancy\PendingPublisherDomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ExternalDomainReadinessTest extends TestCase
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

    private function pending(): array
    {
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $site = Website::create([
            'organisation_id' => $org->id,
            'name' => 'Publisher',
            'domain' => 'publisher.platform-news.example.com',
            'active' => true,
            'domain_verified_at' => now(),
        ]);
        $service = app(PendingPublisherDomains::class);
        $pending = $service->request($site->id, 'publisher.example.org');
        $service->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        return [$site, $pending];
    }

    private function resolver(object $pending, array $ipv4, array $ipv6 = [], bool $txt = true): callable
    {
        return fn ($name, $type) => match ($type) {
            DNS_TXT => $txt ? [['txt' => 'news-platform='.$pending->verification_token]] : [],
            DNS_A => array_map(fn ($ip) => ['ip' => $ip], $ipv4),
            DNS_AAAA => array_map(fn ($ip) => ['ipv6' => $ip], $ipv6),
        };
    }

    public function test_matching_dns_is_ready_without_database_changes_or_token_disclosure(): void
    {
        [$site, $pending] = $this->pending();
        $before = (array) DB::table('pending_publisher_domains')->where('id', $pending->id)->first();
        $report = app(ExternalDomainReadiness::class)->report($site->id, '8.8.8.8', $this->resolver($pending, ['8.8.8.8']));
        $this->assertSame('DNS_READY', $report['status']);
        $this->assertStringNotContainsString($pending->verification_token, json_encode($report));
        $this->assertSame($before, (array) DB::table('pending_publisher_domains')->where('id', $pending->id)->first());
        $this->assertSame('publisher.platform-news.example.com', $site->fresh()->domain);
        $this->assertTrue($site->fresh()->active);
    }

    public function test_wrong_origin_multiple_addresses_ipv6_missing_records_and_revoked_txt_block_readiness(): void
    {
        [$site, $pending] = $this->pending();
        $service = app(ExternalDomainReadiness::class);
        foreach ([
            ['ORIGIN_MISMATCH', ['1.1.1.1'], [], true],
            ['ORIGIN_MISMATCH', ['8.8.8.8', '1.1.1.1'], [], true],
            ['IPV6_REVIEW_REQUIRED', ['8.8.8.8'], ['2001:4860:4860::8888'], true],
            ['IPV4_MISSING', [], [], true],
            ['OWNERSHIP_TXT_MISSING', ['8.8.8.8'], [], false],
        ] as [$status, $ipv4, $ipv6, $txt]) {
            $this->assertSame($status, $service->report($site->id, '8.8.8.8', $this->resolver($pending, $ipv4, $ipv6, $txt))['status']);
        }
        $this->assertSame('DNS_LOOKUP_FAILED', $service->report($site->id, '8.8.8.8', fn () => false)['status']);
    }

    public function test_expiry_and_site_changes_block_readiness_before_dns_lookup(): void
    {
        [$site, $pending] = $this->pending();
        $service = app(ExternalDomainReadiness::class);
        $resolver = fn () => $this->fail('DNS must not be queried');
        $site->update(['active' => false]);
        $this->assertSame('SITE_CHANGED', $service->report($site->id, '8.8.8.8', $resolver)['status']);
        DB::table('pending_publisher_domains')->where('id', $pending->id)->update(['expires_at' => now()->subMinute()]);
        $this->assertSame('REQUEST_EXPIRED', $service->report($site->id, '8.8.8.8', $resolver)['status']);
    }

    public function test_invalid_origin_is_rejected_and_empty_inventory_is_read_only(): void
    {
        foreach (['', '127.0.0.1', '10.0.0.1', '192.0.2.1', '::1'] as $ip) {
            $this->assertFalse(ExternalDomainReadiness::validOrigin($ip));
        }
        $this->artisan('platform:pending-domain-readiness', ['--origin-ip' => '127.0.0.1'])->assertExitCode(1);
        $this->artisan('platform:pending-domain-readiness', ['--origin-ip' => '8.8.8.8'])->assertExitCode(0);
    }
}
