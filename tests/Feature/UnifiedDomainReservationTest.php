<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Website;
use App\Tenancy\PendingPublisherDomains;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class UnifiedDomainReservationTest extends TestCase
{
    use RefreshDatabase;

    private function site(string $slug): Website
    {
        config(['remote.mode' => false, 'lnn.publisher_base_domain' => 'platform.example.com',
            'lnn.platform_host' => 'admin.example.com', 'lnn.public_host' => 'public.example.com']);
        $org = Organisation::create(['name' => $slug, 'slug' => $slug]);
        return Website::create(['organisation_id' => $org->id, 'name' => $slug,
            'domain' => $slug.'.platform.example.com', 'active' => true, 'domain_verified_at' => now()]);
    }

    public function test_canonical_and_pending_claims_are_unique_even_for_raw_writes(): void
    {
        $first = $this->site('first');
        $other = $this->site('other');
        $domains = app(PendingPublisherDomains::class);
        $pending = $domains->request($first->id, 'publisher.example.org');
        $this->assertDatabaseHas('publisher_hostname_claims', [
            'hostname' => 'publisher.example.org', 'claim_type' => 'pending', 'claim_id' => $pending->id,
        ]);
        try {
            DB::transaction(fn () => DB::table('websites')->where('id', $other->id)->update([
                'domain' => 'PUBLISHER.EXAMPLE.ORG',
            ]));
            $this->fail('Raw write bypassed hostname uniqueness.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('publisher_hostname_claims', $e->getMessage());
        }
        $this->assertFalse($domains->cancel($first->id, (int) $pending->id + 1));
        $this->assertTrue($domains->cancel($first->id, $pending->id));
        $this->assertDatabaseMissing('publisher_hostname_claims', ['hostname' => 'publisher.example.org']);
        $other->update(['domain' => 'publisher.example.org']);
        $this->assertDatabaseHas('publisher_hostname_claims', [
            'hostname' => 'publisher.example.org', 'claim_type' => 'canonical', 'claim_id' => $other->id,
        ]);
        $this->assertSame('first.platform.example.com', $first->fresh()->domain);
    }

    public function test_previous_alias_conflicts_are_rejected_even_for_raw_writes(): void
    {
        $site = $this->site('first');
        $other = $this->site('other');
        DB::table('publisher_domain_aliases')->insert([
            'website_id' => $site->id, 'hostname' => 'reserved.platform.example.com',
            'canonical_hostname' => $site->domain, 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            DB::transaction(fn () => DB::table('websites')->where('id', $other->id)
                ->update(['domain' => 'reserved.platform.example.com']));
            $this->fail('Raw write bypassed fallback hostname reservation.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('publisher_hostname_claims', $e->getMessage());
        }
        DB::table('publisher_domain_aliases')->where('website_id', $site->id)->delete();
        $other->update(['domain' => 'reserved.platform.example.com']);
        $this->assertDatabaseHas('publisher_hostname_claims', [
            'hostname' => 'reserved.platform.example.com', 'claim_type' => 'canonical',
        ]);
    }

    public function test_pending_domain_protects_normal_model_mutation(): void
    {
        $site = $this->site('first');
        app(PendingPublisherDomains::class)->request($site->id, 'publisher.example.org');
        $this->expectException(ValidationException::class);
        $site->update(['domain' => 'new.platform.example.com']);
    }

    public function test_superadmin_can_prepare_and_cancel_only_the_scoped_request(): void
    {
        $site = $this->site('first');
        $other = $this->site('other');
        config(['lnn.platform_mfa_required' => false]);
        $admin = \App\Models\User::create(['name' => 'Admin', 'email' => 'admin@example.org',
            'password' => 'TestPassword123!', 'role' => 'platform_admin'])->fresh();
        $this->actingAs($admin, 'platform')->withSession([
            'platform.session.user' => $admin->id,
            'platform.session.version' => $admin->session_version,
        ]);
        $base = 'https://admin.example.com/platform-admin/organisations/'.$site->organisation_id.'/sites/';
        $data = ['hostname' => 'publisher.example.org', 'confirm' => '1'];
        $this->post($base.$other->id.'/pending-domain', $data)->assertNotFound();
        $url = $base.$site->id.'/pending-domain';
        $this->post($url, $data)->assertRedirect();
        $pending = DB::table('pending_publisher_domains')->where('website_id', $site->id)->first();
        $this->assertNotNull($pending);
        $this->assertSame('publisher.example.org', $pending->hostname);
        $this->post($url.'/cancel', ['request_id' => $pending->id + 1, 'confirm' => '1'])->assertSessionHasErrors('hostname');
        $this->assertDatabaseHas('pending_publisher_domains', ['id' => $pending->id]);
        $this->post($url.'/cancel', ['request_id' => $pending->id, 'confirm' => '1'])->assertRedirect();
        $this->assertDatabaseCount('pending_publisher_domains', 0);
        $this->assertSame('first.platform.example.com', $site->fresh()->domain);
        $this->assertTrue($site->fresh()->active);
    }

    public function test_pending_management_routes_are_platform_admin_only(): void
    {
        $site = $this->site('first');
        $base = 'https://admin.example.com/platform-admin/organisations/'.$site->organisation_id.'/sites/'.$site->id.'/pending-domain';
        $this->post($base, ['hostname' => 'publisher.example.org', 'confirm' => '1'])->assertRedirect();
        $this->post($base.'/verify')->assertRedirect();
        $this->post($base.'/cancel', ['request_id' => 1, 'confirm' => '1'])->assertRedirect();
        $this->assertDatabaseCount('pending_publisher_domains', 0);
        $this->post('https://'.$site->domain.'/platform-admin/organisations/'.$site->organisation_id.'/sites/'.$site->id.'/pending-domain',
            ['hostname' => 'publisher.example.org', 'confirm' => '1'])->assertNotFound();
    }
}
