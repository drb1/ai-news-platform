<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use App\Tenancy\PendingPublisherDomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

final class PendingDomainInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_exposes_only_request_identity_and_eligibility(): void
    {
        config(['remote.mode' => false, 'lnn.publisher_base_domain' => 'platform.example.com',
            'lnn.platform_host' => 'admin.example.com', 'lnn.public_host' => 'public.example.com']);
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $site = Website::create(['organisation_id' => $org->id, 'name' => 'Publisher',
            'domain' => 'publisher.platform.example.com', 'active' => true, 'domain_verified_at' => now()]);
        $service = app(PendingPublisherDomains::class);
        $pending = $service->request($site->id, 'publisher.example.org');
        $report = function () {
            $output = new BufferedOutput();
            $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('platform:pending-domain-inventory', [], $output));
            return json_decode($output->fetch(), true, 512, JSON_THROW_ON_ERROR);
        };
        $this->assertSame(['mode' => 'read_only', 'domains' => [[
            'request_id' => $pending->id, 'website_id' => $site->id,
            'hostname' => 'publisher.example.org', 'status' => 'OWNERSHIP_PENDING',
        ]]], $report());
        DB::table('pending_publisher_domains')->where('id', $pending->id)->update(['refresh_requested_at' => now()]);
        $this->assertSame(now()->timestamp, $report()['domains'][0]['refresh_requested_at']);
        $service->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        $this->assertSame('ELIGIBLE', $report()['domains'][0]['status']);
        $site->update(['active' => false]);
        $this->assertSame('INELIGIBLE', $report()['domains'][0]['status']);
        DB::table('pending_publisher_domains')->where('id', $pending->id)->update(['expires_at' => now()->subMinute()]);
        $this->assertSame('EXPIRED', $report()['domains'][0]['status']);
        $service->cancel($site->id);
        $this->assertSame([], $report()['domains']);
    }
}
