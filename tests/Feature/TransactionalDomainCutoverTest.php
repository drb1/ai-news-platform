<?php

namespace Tests\Feature;

use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Plan;
use App\Models\Website;
use App\Tenancy\DomainRoutePreparation;
use App\Tenancy\PendingDomainProbe;
use App\Tenancy\PendingDomainTlsReadiness;
use App\Tenancy\PendingPublisherDomains;
use App\Tenancy\TransactionalDomainCutover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class TransactionalDomainCutoverTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        config(['remote.mode' => false, 'lnn.publisher_base_domain' => 'platform.example.com',
            'lnn.platform_host' => 'admin.example.com', 'lnn.public_host' => 'public.example.com',
            'custom-domain-management.cutover_enabled' => false]);
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $plan = Plan::create(['name' => 'Test', 'code' => 'test-cutover', 'features' => [],
            'website_limit' => 1, 'editor_limit' => 1, 'active' => true]);
        Licence::create(['organisation_id' => $org->id, 'plan_id' => $plan->id, 'kind' => 'complimentary',
            'status' => 'active', 'starts_at' => now()->subDay()]);
        $site = Website::create(['organisation_id' => $org->id, 'name' => 'Publisher',
            'domain' => 'publisher.platform.example.com', 'active' => true,
            'domain_verified_at' => now()->subDay(), 'search_indexing' => true]);
        $domains = app(PendingPublisherDomains::class);
        $pending = $domains->request($site->id, 'publisher.example.org');
        $domains->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        $resolver = fn ($name, $type) => match ($type) {
            DNS_TXT => [['txt' => 'news-platform='.$pending->verification_token]],
            DNS_A => [['ip' => '8.8.8.8']],
            DNS_AAAA => [],
        };
        $this->assertTrue(app(PendingDomainTlsReadiness::class)->record($site->id, '8.8.8.8',
            app(PendingDomainProbe::class)->proof($pending->hostname), $resolver));
        $report = app(DomainRoutePreparation::class)->plan($site->id, '8.8.8.8', $resolver);
        return [$site, $pending, $resolver, $report];
    }

    public function test_activation_is_disabled_by_default_and_rejects_wrong_proof(): void
    {
        [$site, $pending, $resolver, $report] = $this->fixture();
        $engine = app(TransactionalDomainCutover::class);
        try {
            $engine->activate($site->id, '8.8.8.8', $report['current_proof'], $report['pending_proof'], $resolver);
            $this->fail('Disabled activation accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('disabled', $e->getMessage());
        }
        config(['custom-domain-management.cutover_enabled' => true]);
        try {
            $engine->activate($site->id, '8.8.8.8', str_repeat('0', 64), $report['pending_proof'], $resolver);
            $this->fail('Wrong proof accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('matching host proofs', $e->getMessage());
        }
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
        $this->assertDatabaseHas('pending_publisher_domains', ['id' => $pending->id]);
        $this->assertDatabaseCount('publisher_domain_aliases', 0);
    }

    public function test_transaction_preserves_identity_and_supports_exact_rollback(): void
    {
        [$site, $pending, $resolver, $report] = $this->fixture();
        config(['custom-domain-management.cutover_enabled' => true]);
        $engine = app(TransactionalDomainCutover::class);
        $originalToken = $site->domain_token;
        $originalVerified = $site->domain_verified_at->toDateTimeString();
        $cutoverId = (string) \Illuminate\Support\Str::uuid();
        $result = $engine->activate($site->id, '8.8.8.8', $report['current_proof'], $report['pending_proof'], $resolver, $cutoverId);
        $this->assertSame($cutoverId, $result['cutover_id']);
        $this->assertSame('ACTIVATED', $result['status']);
        $this->assertSame('publisher.example.org', $site->fresh()->domain);
        $this->assertTrue($site->fresh()->active);
        $this->assertFalse($site->fresh()->search_indexing);
        $this->assertDatabaseCount('pending_publisher_domains', 0);
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $pending->hostname, 'claim_type' => 'canonical']);
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $pending->original_hostname, 'claim_type' => 'alias']);
        $this->assertStringNotContainsString($originalToken, json_encode($engine->status($site->id)));
        $this->get('https://'.$pending->original_hostname.'/news/story?edition=en')
            ->assertStatus(302)->assertRedirect('https://'.$pending->hostname.'/news/story?edition=en');
        $this->get('https://'.$pending->hostname.DomainRoutePreparation::PATH)->assertOk()->assertContent($report['expected_canonical_proof']);
        try {
            $engine->rollback($site->id, '00000000-0000-4000-8000-000000000000');
            $this->fail('Wrong cutover accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('rollback refused', $e->getMessage());
        }
        config(['custom-domain-management.cutover_enabled' => false]);
        $this->assertSame('ROLLED_BACK', $engine->rollback($site->id, $result['cutover_id'])['status']);
        $site->refresh();
        $this->assertSame($pending->original_hostname, $site->domain);
        $this->assertSame($originalToken, $site->domain_token);
        $this->assertSame($originalVerified, $site->domain_verified_at->toDateTimeString());
        $this->assertTrue($site->active);
        $this->assertTrue($site->search_indexing);
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $pending->hostname, 'claim_type' => 'alias']);
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $pending->original_hostname, 'claim_type' => 'canonical']);
        $this->get('https://'.$pending->hostname.'/')->assertNotFound();
        $this->get('https://'.$site->domain.DomainRoutePreparation::PATH)->assertOk()->assertContent($report['current_proof']);
    }

    public function test_release_requires_exact_rollback_and_retains_canonical_claim(): void
    {
        [$site, $pending, $resolver, $report] = $this->fixture();
        config(['custom-domain-management.cutover_enabled' => true]);
        $engine = app(TransactionalDomainCutover::class);
        $result = $engine->activate($site->id, '8.8.8.8', $report['current_proof'], $report['pending_proof'], $resolver);
        $cutover = $result['cutover_id'];
        try {
            $engine->release($site->id, $pending->hostname, $cutover, $report['current_proof']);
            $this->fail('Active domain release accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('release refused', $e->getMessage());
        }
        $engine->rollback($site->id, $cutover);
        $this->assertDatabaseHas('publisher_domain_aliases', [
            'website_id' => $site->id, 'hostname' => $pending->hostname, 'rolled_back_cutover_id' => $cutover,
        ]);
        foreach ([
            [$pending->hostname, '00000000-0000-4000-8000-000000000000', $report['current_proof']],
            [$pending->hostname, $cutover, str_repeat('0', 64)],
            ['other.example.org', $cutover, $report['current_proof']],
        ] as [$host, $uuid, $proof]) {
            try {
                $engine->release($site->id, $host, $uuid, $proof);
                $this->fail('Invalid release accepted.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('release refused', $e->getMessage());
            }
        }
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $pending->hostname, 'claim_type' => 'alias']);
        config(['custom-domain-management.cutover_enabled' => false]);
        $released = $engine->release($site->id, $pending->hostname, $cutover, $report['current_proof']);
        $this->assertSame('RELEASED', $released['status']);
        $this->assertDatabaseMissing('publisher_hostname_claims', ['hostname' => $pending->hostname]);
        $this->assertDatabaseHas('publisher_hostname_claims', [
            'hostname' => $pending->original_hostname, 'claim_type' => 'canonical', 'claim_id' => $site->id,
        ]);
        $this->assertTrue($site->fresh()->active);
        $new = app(PendingPublisherDomains::class)->request($site->id, $pending->hostname);
        $this->assertNotSame($pending->verification_token, $new->verification_token);
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
    }

    public function test_optional_www_alias_is_verified_and_emergency_rollback_retains_both_claims(): void
    {
        [$site, $pending, $resolver, $report] = $this->fixture();
        config(['custom-domain-management.cutover_enabled' => true]);
        $engine = app(TransactionalDomainCutover::class);
        $result = $engine->activate($site->id, '8.8.8.8', $report['current_proof'], $report['pending_proof'], $resolver);
        $aliases = app(\App\Tenancy\VerifiedWwwAlias::class);
        $row = $aliases->request($site->id);
        $host = 'www.'.$pending->hostname;
        $this->assertSame($host, $row->hostname);
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $host, 'claim_type' => 'alias']);
        $this->get('https://'.$host.'/')->assertNotFound();
        $proof = $aliases->proof($host);
        $this->get('https://'.$host.\App\Tenancy\VerifiedWwwAlias::PATH)->assertOk()->assertContent($proof);
        $canonicalResolver = fn ($name, $type) => match ($type) {
            DNS_TXT => $name === '_news-platform.'.$pending->hostname.'.' ? [['txt'=>'news-platform='.$pending->verification_token]] : [],
            DNS_A => [['ip'=>'8.8.8.8']],
            DNS_AAAA, DNS_NS, DNS_CNAME => [],
        };
        $this->assertSame('DNS_READY', $aliases->plan($site->id, '8.8.8.8', $canonicalResolver)['status']);
        $cnameResolver = fn ($name, $type) => $name === $host.'.' && $type === DNS_CNAME
            ? [['type'=>'CNAME','target'=>$pending->hostname.'.']] : $canonicalResolver($name,$type);
        $this->assertSame('DNS_READY', $aliases->plan($site->id, '8.8.8.8', $cnameResolver)['status']);
        $delegated = fn ($name,$type) => $type === DNS_NS ? [['type'=>'NS','target'=>'ns.example.net']] : $canonicalResolver($name,$type);
        $this->assertSame('OWNERSHIP_TXT_MISSING', $aliases->plan($site->id,'8.8.8.8',$delegated)['status']);
        $wrongCname = fn ($name,$type) => $type === DNS_CNAME ? [['type'=>'CNAME','target'=>'other.example.org']] : $canonicalResolver($name,$type);
        $this->assertSame('ORIGIN_MISMATCH', $aliases->plan($site->id,'8.8.8.8',$wrongCname)['status']);
        $wwwResolver = fn ($name, $type) => match ($type) {
            DNS_TXT => [['txt' => 'news-platform='.$row->www_token]],
            DNS_A => [['ip' => '8.8.8.8']],
            DNS_AAAA => [],
        };
        $this->assertSame('ORIGIN_MISMATCH', $aliases->plan($site->id, '8.8.8.8',
            fn ($name, $type) => $type === DNS_AAAA ? [['ipv6' => '2001:4860:4860::8888']] : $wwwResolver($name, $type)
        )['status']);
        $this->assertSame('DNS_LOOKUP_FAILED', $aliases->plan($site->id, '8.8.8.8',
            fn ($name, $type) => $type === DNS_A ? false : $wwwResolver($name, $type)
        )['status']);
        $plan = $aliases->plan($site->id, '8.8.8.8', $wwwResolver);
        $this->assertSame('DNS_READY', $plan['status']);
        $this->assertSame($proof, $plan['expected_proof']);
        $this->assertSame('ACTIVE', $aliases->activate($site->id, '8.8.8.8', $row->id, $proof, $wwwResolver)['status']);
        $this->get('https://'.$host.'/news/story?edition=en')->assertStatus(302)
            ->assertRedirect('https://'.$pending->hostname.'/news/story?edition=en');
        $this->get('https://'.$host.'/newsroom')->assertNotFound();
        $this->assertSame($pending->hostname, $site->fresh()->domain);
        config(['custom-domain-management.cutover_enabled' => false]);
        $this->assertSame('ROLLED_BACK', $engine->rollback($site->id, $result['cutover_id'])['status']);
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
        $this->assertTrue($site->fresh()->active);
        $this->assertDatabaseHas('publisher_domain_aliases', [
            'id' => $row->id, 'www_state' => 'disabled', 'www_verified_at' => null,
        ]);
        $this->get('https://'.$host.'/')->assertNotFound();
        $this->get('https://'.$host.\App\Tenancy\VerifiedWwwAlias::PATH)->assertNotFound();
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $host, 'claim_type' => 'alias']);
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $pending->hostname, 'claim_type' => 'alias']);
        $this->get('https://'.$pending->original_hostname.DomainRoutePreparation::PATH)
            ->assertOk()->assertContent($report['current_proof']);
        $this->assertSame('RELEASED', $engine->release($site->id, $pending->hostname,
            $result['cutover_id'], $report['current_proof'])['status']);
        $this->assertDatabaseMissing('publisher_hostname_claims', ['hostname' => $host]);
        $this->assertDatabaseMissing('publisher_hostname_claims', ['hostname' => $pending->hostname]);
        $this->assertDatabaseHas('publisher_hostname_claims', ['hostname' => $pending->original_hostname, 'claim_type' => 'canonical']);
    }

    public function test_stale_tls_refuses_activation(): void
    {
        [$site, $pending, $resolver, $report] = $this->fixture();
        config(['custom-domain-management.cutover_enabled' => true]);
        $this->travel(11)->minutes();
        $this->expectException(RuntimeException::class);
        app(TransactionalDomainCutover::class)->activate($site->id, '8.8.8.8',
            $report['current_proof'], $report['pending_proof'], $resolver);
    }
}
