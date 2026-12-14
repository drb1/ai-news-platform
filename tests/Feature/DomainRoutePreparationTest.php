<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use App\Tenancy\DomainRoutePreparation;
use App\Tenancy\PendingPublisherDomains;
use App\Tenancy\PendingDomainProbe;
use App\Tenancy\PendingDomainTlsReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainRoutePreparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_route_identity_is_distinct_and_pending_host_serves_no_news(): void
    {
        config(['remote.mode' => false, 'lnn.publisher_base_domain' => 'platform.example.com',
            'lnn.platform_host' => 'admin.example.com', 'lnn.public_host' => 'public.example.com']);
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $site = Website::create(['organisation_id' => $org->id, 'name' => 'Publisher',
            'domain' => 'publisher.platform.example.com', 'active' => true, 'domain_verified_at' => now()]);
        $service = app(PendingPublisherDomains::class);
        $pending = $service->request($site->id, 'publisher.example.org');
        $path = DomainRoutePreparation::PATH;
        $this->get('https://publisher.example.org'.$path)->assertNotFound();
        $service->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        $resolver = fn ($name, $type) => match ($type) {
            DNS_TXT => [['txt' => 'news-platform='.$pending->verification_token]],
            DNS_A => [['ip' => '8.8.8.8']],
            DNS_AAAA => [],
        };
        $proof = app(PendingDomainProbe::class)->proof($pending->hostname);
        $this->assertTrue(app(PendingDomainTlsReadiness::class)->record($site->id, '8.8.8.8', $proof, $resolver));
        $plan = app(DomainRoutePreparation::class)->plan($site->id, '8.8.8.8', $resolver);
        $this->assertSame('PREFLIGHT_READY', $plan['status']);
        $this->assertNotSame($plan['pending_proof'], $proof);
        $this->assertNotSame($plan['current_proof'], $plan['pending_proof']);
        $this->get('https://'.$site->domain.$path)->assertOk()->assertContent($plan['current_proof']);
        $this->get('https://publisher.example.org'.$path)->assertOk()->assertContent($plan['pending_proof']);
        $this->get('https://publisher.example.org/')->assertNotFound();
        $this->get('https://publisher.example.org/newsroom')->assertNotFound();
        $this->get('https://unrelated.example.org'.$path)->assertNotFound();
        $this->assertSame('publisher.platform.example.com', $site->fresh()->domain);
        $service->cancel($site->id);
        $this->get('https://publisher.example.org'.$path)->assertNotFound();
    }
}
