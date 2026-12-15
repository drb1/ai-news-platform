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

    public function test_transient_empty_txt_and_failed_a_lookup_recover_without_accepting_conflicting_answers(): void
    {
        [$site, $pending] = $this->pending();
        $counts = [];
        $resolver = function ($name, $type) use ($pending, &$counts) {
            $counts[$type] = ($counts[$type] ?? 0) + 1;
            return match ($type) {
                DNS_TXT => $counts[$type] < 3 ? [] : [['txt'=>'news-platform='.$pending->verification_token]],
                DNS_A => $counts[$type] === 1 ? false : [['ip'=>'8.8.8.8']],
                DNS_AAAA => [],
            };
        };
        $this->assertSame('DNS_READY', app(ExternalDomainReadiness::class)->report($site->id, '8.8.8.8', $resolver)['status']);
        $this->assertSame(3, $counts[DNS_TXT]);
        $this->assertSame(2, $counts[DNS_A]);
        $attempts = 0;
        $this->assertSame('OWNERSHIP_TXT_MISSING', \App\Editorial\DomainVerification::ownershipStatus(
            $pending->hostname, $pending->verification_token, function () use (&$attempts) {
                $attempts++;
                return [['txt'=>'news-platform=wrong']];
            }
        ));
        $this->assertSame(1, $attempts);
    }

    public function test_host_diagnostics_are_allowlisted_and_scoped_to_the_exact_request(): void
    {
        [$site, $pending] = $this->pending();
        $this->artisan('platform:domain-check-result', ['website'=>$site->id,'request'=>$pending->id,'status'=>'secret'])->assertExitCode(1);
        $this->artisan('platform:domain-check-result', ['website'=>$site->id,'request'=>$pending->id+1,'status'=>'TLS_PENDING'])->assertExitCode(0);
        $this->assertDatabaseHas('pending_publisher_domains', ['id'=>$pending->id,'last_check_status'=>'OWNERSHIP_VERIFIED']);
        $this->artisan('platform:domain-check-result', ['website'=>$site->id,'request'=>$pending->id,'status'=>'TLS_PENDING','--retry-in'=>300])->assertExitCode(0);
        $this->assertDatabaseHas('pending_publisher_domains', ['id'=>$pending->id,'last_check_status'=>'TLS_PENDING']);
        $this->assertNotNull(DB::table('pending_publisher_domains')->where('id',$pending->id)->value('next_check_at'));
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

    public function test_shared_dns_policy_uses_exact_txt_and_rejects_unexpected_aaaa_records(): void
    {
        [$site, $pending] = $this->pending();
        $calls = [];
        $resolver = function ($name, $type) use ($pending, &$calls) {
            $calls[] = [$name, $type];
            return match ($type) {
                DNS_TXT => [['txt' => 'news-platform='.$pending->verification_token]],
                DNS_A => [['ip' => '8.8.8.8'], ['ip' => '8.8.8.8']],
                DNS_AAAA => [['type' => 'CNAME', 'target' => 'other.example.org']],
            };
        };
        $report = app(ExternalDomainReadiness::class)->report($site->id, '8.8.8.8', $resolver);
        $this->assertSame('IPV6_REVIEW_REQUIRED', $report['status']);
        $this->assertSame(['8.8.8.8'], $report['ipv4']);
        $this->assertSame([
            ['_news-platform.publisher.example.org.', DNS_TXT],
            ['publisher.example.org.', DNS_A],
            ['publisher.example.org.', DNS_AAAA],
        ], $calls);
        $this->assertStringNotContainsString($pending->verification_token, json_encode($report));
        $this->assertSame('OWNERSHIP_TXT_MISSING', \App\Editorial\DomainVerification::ownershipStatus(
            $pending->hostname, $pending->verification_token, fn () => [['txt' => 'news-platform='.$pending->verification_token.'-wrong']]
        ));
        $this->assertSame('DNS_LOOKUP_FAILED', \App\Editorial\DomainVerification::ownershipStatus(
            $pending->hostname, $pending->verification_token, fn () => false
        ));
        $this->assertSame('OWNERSHIP_TXT_MISSING', \App\Editorial\DomainVerification::ownershipStatus(
            'https://invalid.example.org', $pending->verification_token, fn () => $this->fail('Invalid hostname reached DNS')
        ));
    }

    public function test_pending_proof_keeps_existing_digest_and_shares_eligibility_rules(): void
    {
        [$site, $pending] = $this->pending();
        $probe = app(\App\Tenancy\PendingDomainProbe::class);
        $expected = hash('sha256', 'news-platform-probe-v1|'.$pending->id.'|'.$pending->hostname.'|'.$pending->verification_token);
        $this->assertSame($expected, $probe->proof($pending->hostname));
        $site->update(['active' => false]);
        $this->assertNull($probe->proof($pending->hostname));
        $this->assertSame('SITE_CHANGED', ExternalDomainReadiness::pendingBlocker($site->id, $pending));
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
