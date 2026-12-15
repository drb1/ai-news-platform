<?php

namespace Tests\Feature;

use App\Models\Licence;
use App\Models\CustomerAccount;
use App\Tenancy\PendingDomainProbe;
use App\Tenancy\PendingDomainTlsReadiness;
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

    private function customer(Website $site, string $email = 'owner@example.org', bool $linked = true): CustomerAccount
    {
        $account = CustomerAccount::create(['name' => 'Customer', 'email' => $email,
            'password' => 'TestPassword123!'])->fresh();
        if ($linked) {
            DB::table('customer_organisations')->insert([
                'customer_account_id' => $account->id, 'organisation_id' => $site->organisation_id,
            ]);
        }
        return $account;
    }

    private function attest(Website $site, object $pending): void
    {
        $this->travel(2)->seconds();
        $domains = app(PendingPublisherDomains::class);
        $this->assertTrue($domains->verify($site->id, fn () => [['txt' => 'news-platform='.$pending->verification_token]]));
        $resolver = fn ($name, $type) => match ($type) {
            DNS_TXT => [['txt' => 'news-platform='.$pending->verification_token]],
            DNS_A => [['ip' => '8.8.8.8']],
            DNS_AAAA => [],
        };
        $this->assertTrue(app(PendingDomainTlsReadiness::class)->record($site->id, '8.8.8.8',
            app(PendingDomainProbe::class)->proof($pending->hostname), $resolver));
    }

    public function test_customer_connection_waits_for_fresh_tls_without_second_approval(): void
    {
        [$site, $pending] = $this->fixture();
        $account = $this->customer($site);
        $ops = app(PublisherDomainOperations::class);
        $url = 'https://admin.example.com/platform-admin/customer/publishers/'.$site->id.'/domains';
        $this->actingAs($account, 'customer')->withSession([
            'customer_id' => $account->id, 'customer_version' => $account->session_version,
        ]);
        $this->get($url)->assertOk()->assertSee('Connect a custom domain');
        $this->post($url, ['action' => 'connect', 'hostname' => $pending->hostname, 'confirm' => '1'])->assertRedirect();
        $row = DB::table('publisher_domain_operations')->where('website_id', $site->id)->first();
        $this->assertSame('waiting_dns', $row->state);
        $this->assertSame('customer', $row->actor_kind);
        $audit = \App\Models\PlatformAudit::where('action', 'website.domain_operation_requested')
            ->where('subject_id', $site->id)->latest('id')->firstOrFail();
        $this->assertNull($audit->user_id);
        $this->assertSame('customer', $audit->details['actor_kind']);
        $this->assertSame($account->id, $audit->details['actor_id']);
        $this->assertNull($ops->claim());
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
        $this->attest($site, $pending);
        $job = $ops->claim();
        $this->assertSame($row->operation_key, $job['operation_key']);
        $this->assertTrue($job['automatic']);
        $this->assertSame((string) $pending->id, $job['target_id']);
        $this->assertTrue($ops->finish($job['operation_key'], 'retry_dns'));
        $this->assertNull($ops->claim(), 'Do not retry without a new host attestation.');
        $this->attest($site, $pending);
        $this->assertSame($row->operation_key, $ops->claim()['operation_key']);
        $this->assertTrue($ops->finish($row->operation_key, 'verification_failed'));
        $this->assertNull($ops->claim(), 'Never replay an uncertain cutover automatically.');
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
    }

    public function test_customer_refresh_requests_a_host_retry_without_changing_consent_or_tls_proof(): void
    {
        [$site, $pending] = $this->fixture();
        $account = $this->customer($site);
        $ops = app(PublisherDomainOperations::class);
        $approval = $ops->connect($site->id, $account->id, 'customer', $pending->hostname);
        $url = 'https://admin.example.com/platform-admin/customer/publishers/'.$site->id.'/domains';
        $this->actingAs($account, 'customer')->withSession([
            'customer_id' => $account->id, 'customer_version' => $account->session_version,
        ]);
        $this->get($url)->assertOk()->assertSee('Refresh domain status');
        $this->assertNull(DB::table('pending_publisher_domains')->where('id', $pending->id)->value('refresh_requested_at'));
        $this->post($url.'/refresh', ['request_id' => $pending->id + 1])->assertSessionHasErrors('domain_operation');
        $this->post($url.'/refresh', ['request_id' => $pending->id])->assertRedirect();
        $first = DB::table('pending_publisher_domains')->where('id', $pending->id)->first();
        $this->assertNotNull($first->refresh_requested_at);
        $this->travel(30)->seconds();
        $this->post($url.'/refresh', ['request_id' => $pending->id])->assertRedirect();
        $this->assertSame($first->refresh_requested_at, DB::table('pending_publisher_domains')->where('id', $pending->id)->value('refresh_requested_at'));
        $this->travel(3)->minutes();
        $this->post($url.'/refresh', ['request_id' => $pending->id])->assertRedirect();
        $this->assertNotSame($first->refresh_requested_at, DB::table('pending_publisher_domains')->where('id', $pending->id)->value('refresh_requested_at'));
        $this->assertDatabaseHas('publisher_domain_operations', ['operation_key' => $approval->operation_key, 'state' => 'waiting_dns']);
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
        $this->assertNull($ops->claim());
        $other = $this->customer($site, 'refresh-other@example.org', false);
        $this->actingAs($other, 'customer')->withSession([
            'customer_id' => $other->id, 'customer_version' => $other->session_version,
        ]);
        $this->post($url.'/refresh', ['request_id' => $pending->id])->assertNotFound();
    }

    public function test_customer_cannot_manage_another_publishers_hostname_or_operation(): void
    {
        [$site, $pending] = $this->fixture();
        $account = $this->customer($site, 'unlinked@example.org', false);
        $url = 'https://admin.example.com/platform-admin/customer/publishers/'.$site->id.'/domains';
        $this->actingAs($account, 'customer')->withSession([
            'customer_id' => $account->id, 'customer_version' => $account->session_version,
        ]);
        $this->get($url)->assertNotFound();
        $this->post($url, ['action' => 'connect', 'hostname' => $pending->hostname, 'confirm' => '1'])->assertNotFound();
        $this->assertDatabaseCount('publisher_domain_operations', 0);
    }

    public function test_revoked_customer_cannot_trigger_waiting_connection(): void
    {
        [$site, $pending] = $this->fixture();
        $account = $this->customer($site);
        $ops = app(PublisherDomainOperations::class);
        $approval = $ops->connect($site->id, $account->id, 'customer', $pending->hostname);
        DB::table('customer_organisations')->where('customer_account_id', $account->id)->delete();
        $this->attest($site, $pending);
        $this->assertNull($ops->claim());
        $this->assertDatabaseHas('publisher_domain_operations', ['operation_key' => $approval->operation_key, 'state' => 'review']);
    }

    public function test_superadmin_uses_same_waiting_connection_and_can_cancel_before_activation(): void
    {
        [$site, $pending, $admin] = $this->fixture();
        $this->actingAs($admin, 'platform')->withSession([
            'platform.session.user' => $admin->id, 'platform.session.version' => $admin->session_version,
        ]);
        $url = 'https://admin.example.com/platform-admin/organisations/'.$site->organisation_id.'/sites/'.$site->id.'/pending-domain';
        $this->post($url, ['hostname' => $pending->hostname, 'auto_connect' => '1', 'confirm' => '1'])->assertRedirect();
        $this->assertDatabaseHas('publisher_domain_operations', ['website_id' => $site->id, 'state' => 'waiting_dns', 'actor_kind' => 'platform']);
        $this->post($url.'/cancel', ['request_id' => $pending->id, 'confirm' => '1'])->assertRedirect();
        $this->assertDatabaseMissing('pending_publisher_domains', ['id' => $pending->id]);
        $this->assertDatabaseHas('publisher_domain_operations', ['website_id' => $site->id, 'state' => 'dismissed']);
        $this->assertSame($pending->original_hostname, $site->fresh()->domain);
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
