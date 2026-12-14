<?php

namespace Tests\Feature;

use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Plan;
use App\Models\User;
use App\Models\Website;
use App\Tenancy\PendingPublisherDomains;
use App\Tenancy\PublisherDomainOperations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SuperadminDomainOperationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        config(['remote.mode' => false, 'lnn.publisher_base_domain' => 'platform.example.com',
            'lnn.platform_host' => 'admin.example.com', 'lnn.public_host' => 'public.example.com',
            'lnn.platform_mfa_required' => false, 'custom-domain-management.cutover_enabled' => true,
            'custom-domain-management.origin_ipv4' => '8.8.8.8']);
        $org = Organisation::create(['name' => 'Publisher', 'slug' => 'publisher']);
        $plan = Plan::create(['name' => 'Test', 'code' => 'domain-operations', 'features' => [],
            'website_limit' => 1, 'editor_limit' => 1, 'active' => true]);
        Licence::create(['organisation_id' => $org->id, 'plan_id' => $plan->id, 'kind' => 'complimentary',
            'status' => 'active', 'starts_at' => now()->subDay()]);
        $site = Website::create(['organisation_id' => $org->id, 'name' => 'Publisher',
            'domain' => 'publisher.platform.example.com', 'active' => true, 'domain_verified_at' => now()]);
        $pending = app(PendingPublisherDomains::class)->request($site->id, 'publisher.example.org');
        app(PendingPublisherDomains::class)->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.org',
            'password' => 'TestPassword123!', 'role' => 'platform_admin'])->fresh();
        return [$site, $pending, $admin];
    }

    public function test_superadmin_approval_never_changes_canonical_domain_and_is_exactly_scoped(): void
    {
        [$site, $pending, $admin] = $this->fixture();
        $url = 'https://admin.example.com/platform-admin/organisations/'.$site->organisation_id.'/sites/'.$site->id.'/domain-operation';
        $data = ['action' => 'activate', 'target_id' => (string) $pending->id,
            'hostname' => $pending->hostname, 'confirm_hostname' => $pending->hostname, 'confirm' => '1'];
        $this->post($url, $data)->assertRedirect();
        $this->assertDatabaseCount('publisher_domain_operations', 0);
        $this->actingAs($admin, 'platform')->withSession([
            'platform.session.user' => $admin->id, 'platform.session.version' => $admin->session_version,
        ]);
        $this->post($url, array_replace($data, ['confirm_hostname' => 'wrong.example.org']))->assertSessionHasErrors('domain_operation');
        $this->post($url, array_replace($data, ['target_id' => (string) ($pending->id + 1)]))->assertSessionHasErrors('domain_operation');
        config(['custom-domain-management.cutover_enabled' => false]);
        $this->post($url, $data)->assertSessionHasErrors('domain_operation');
        config(['custom-domain-management.cutover_enabled' => true]);
        $this->post($url, $data)->assertRedirect();
        $row = DB::table('publisher_domain_operations')->where('website_id', $site->id)->first();
        $this->assertSame('queued', $row->state);
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
        $this->assertDatabaseCount('publisher_domain_aliases', 0);
        $ops = app(PublisherDomainOperations::class);
        $job = $ops->claim();
        $this->assertSame($row->operation_key, $job['operation_key']);
        $this->assertSame((string) $pending->id, $job['target_id']);
        $this->assertSame($pending->hostname, $job['hostname']);
        $this->assertNull($ops->claim());
        $this->assertFalse($ops->finish('00000000-0000-4000-8000-000000000000', 'completed'));
        $this->assertTrue($ops->finish($job['operation_key'], 'verification_failed'));
        $this->assertDatabaseHas('publisher_domain_operations', ['operation_key' => $job['operation_key'], 'state' => 'review']);
        $this->assertNull($ops->claim());
        $ops->dismiss($site->id, $admin->id, $job['operation_key']);
        $this->assertDatabaseHas('publisher_domain_operations', ['operation_key' => $job['operation_key'], 'state' => 'dismissed']);
    }

    public function test_queued_approval_blocks_conflicting_pending_request_cancellation(): void
    {
        [$site, $pending, $admin] = $this->fixture();
        app(PublisherDomainOperations::class)->request($site->id, $admin->id, 'activate', (string) $pending->id, $pending->hostname);
        $this->expectException(ValidationException::class);
        app(PendingPublisherDomains::class)->cancel($site->id, (int) $pending->id);
    }

    public function test_expired_approval_is_not_executed(): void
    {
        [$site, $pending, $admin] = $this->fixture();
        $ops = app(PublisherDomainOperations::class);
        $job = $ops->request($site->id, $admin->id, 'activate', (string) $pending->id, $pending->hostname);
        $this->travel(31)->minutes();
        $this->assertNull($ops->claim());
        $this->assertDatabaseHas('publisher_domain_operations', ['operation_key' => $job->operation_key,
            'state' => 'review', 'result' => 'expired_or_changed']);
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
    }
}
