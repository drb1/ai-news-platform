<?php

namespace Tests\Feature;

use App\Commercial\PublisherCustomerAccounts;
use App\Commercial\CustomerSession;
use App\Commercial\PublisherOwnerSignIn;
use App\Models\CustomerAccount;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Plan;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PublisherCustomerAccessTest extends TestCase
{
    use RefreshDatabase;

    private function configurePlatform(): Plan
    {
        config(['remote.mode' => false, 'lnn.platform_host' => 'admin.example.org',
            'lnn.public_host' => 'www.example.org', 'lnn.publisher_base_domain' => 'sites.example.org',
            'lnn.platform_mfa_required' => false, 'cache.default' => 'array']);
        return Plan::create(['name' => 'Publisher', 'code' => 'publisher-fixture', 'features' => ['cms'],
            'website_limit' => 5, 'editor_limit' => 10, 'active' => true]);
    }

    private function site(Plan $plan, string $slug): Website
    {
        $org = Organisation::create(['name' => $slug, 'slug' => $slug]);
        Licence::create(['organisation_id' => $org->id, 'plan_id' => $plan->id, 'kind' => 'complimentary',
            'status' => 'active', 'starts_at' => now()->subDay()]);
        return Website::create(['organisation_id' => $org->id, 'name' => $slug, 'domain' => $slug.'.sites.example.org',
            'active' => true, 'domain_verified_at' => now()]);
    }

    private function customer(string $email): CustomerAccount
    {
        return CustomerAccount::create(['name' => 'Customer', 'email' => $email, 'password' => 'existing-customer-password'])->fresh();
    }

    private function owner(Website $site, string $email): User
    {
        $owner = User::create(['name' => 'Owner', 'email' => $email, 'password' => 'existing-newsroom-password', 'role' => 'editor'])->fresh();
        $site->members()->attach($owner->id, ['role' => 'owner']);
        return $owner;
    }

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@example.org',
            'password' => 'existing-admin-password', 'role' => 'platform_admin'])->fresh();
    }

    public function test_superadmin_creates_owner_and_matching_customer_with_one_email(): void
    {
        $plan = $this->configurePlatform();
        $admin = $this->admin();
        $this->actingAs($admin, 'platform')->withSession([
            'platform.session.user' => $admin->id, 'platform.session.version' => $admin->session_version,
        ]);
        $this->post('https://admin.example.org/platform-admin/organisations', [
            'name' => 'New Publisher', 'slug' => 'new-publisher', 'domain' => 'new-publisher.sites.example.org',
            'plan_id' => $plan->id, 'kind' => 'complimentary', 'owner_name' => 'Owner',
            'owner_email' => 'Owner@Example.org', 'password_setup' => 'email',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $site = Website::where('domain', 'new-publisher.sites.example.org')->firstOrFail();
        $customer = CustomerAccount::where('email', 'owner@example.org')->firstOrFail();
        $owner = $site->members()->wherePivot('role', 'owner')->firstOrFail();
        $this->assertSame($customer->email, $owner->email);
        $this->assertTrue($customer->verification_required);
        $this->assertNull($customer->email_verified_at);
        $this->assertDatabaseHas('customer_organisations', ['organisation_id' => $site->organisation_id, 'customer_account_id' => $customer->id]);
        $this->assertTrue($owner->password_setup_pending);
    }

    public function test_existing_owner_and_customer_are_linked_without_resetting_passwords_and_reused_for_another_website(): void
    {
        $plan = $this->configurePlatform();
        $site = $this->site($plan, 'first');
        $next = $this->site($plan, 'second');
        $customer = $this->customer('owner@example.org');
        $owner = $this->owner($site, $customer->email);
        $password = $owner->password;
        $customerPassword = $customer->password;
        $service = app(PublisherCustomerAccounts::class);
        DB::transaction(function () use ($service, $site, $owner, $next, $customer) {
            $this->assertSame($customer->id, $service->linkExisting($site, $owner)->id);
            $this->assertSame($customer->id, $service->linkExisting($site, $owner)->id);
            $service->assign($next, $owner->name, $owner->email, $customer);
            $this->assertSame($owner->id, $service->createOwner($next, [
                'owner_name' => $owner->name, 'owner_email' => $owner->email, 'password_setup' => 'email',
            ], $customer)->id);
        });
        $this->assertDatabaseCount('customer_accounts', 1);
        $this->assertDatabaseCount('customer_organisations', 2);
        $this->assertSame($password, $owner->fresh()->password);
        $this->assertSame($customerPassword, $customer->fresh()->password);
        $this->assertSame($owner->id, app(PublisherOwnerSignIn::class)->owner($customer, $next)->id);
    }

    public function test_recognised_newsroom_password_can_become_customer_password_after_email_verification(): void
    {
        $site = $this->site($this->configurePlatform(), 'first');
        $customer = $this->customer('owner@example.org');
        $customer->forceFill(['verification_required' => true])->save();
        $owner = $this->owner($site, $customer->email);
        DB::table('customer_organisations')->insert(['organisation_id' => $site->organisation_id, 'customer_account_id' => $customer->id]);
        $portal = 'https://admin.example.org/platform-admin/customer';
        $credentials = ['email' => $customer->email, 'password' => 'existing-newsroom-password'];

        $this->post($portal.'/login', $credentials)->assertRedirect($portal.'/security/verify');
        $this->assertGuest('customer');
        $this->assertTrue(Hash::check('existing-customer-password', $customer->fresh()->password));
        $this->assertDatabaseHas('customer_security_tokens', ['customer_account_id' => $customer->id, 'purpose' => 'verify']);
        $this->get($portal.'/security/verify')->assertOk()->assertSee($customer->email);
        $code = str_repeat('a', 64);
        DB::table('customer_security_tokens')->where('customer_account_id', $customer->id)->update(['digest' => hash('sha256', $code)]);
        $this->post($portal.'/security/verify', ['code' => $code, 'password' => $credentials['password'], 'password_confirmation' => $credentials['password']])->assertRedirect($portal.'/login');
        $this->assertNotNull($customer->fresh()->email_verified_at);
        $this->post($portal.'/login', $credentials)->assertRedirect($portal);
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertTrue(Hash::check($credentials['password'], $owner->fresh()->password));
    }

    public function test_linked_established_customer_password_recovery_requires_code_and_retains_mfa(): void
    {
        $site = $this->site($this->configurePlatform(), 'first');
        $customer = $this->customer('owner@example.org');
        $customer->forceFill(['totp_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $owner = $this->owner($site, $customer->email);
        $portal = 'https://admin.example.org/platform-admin/customer';
        $credentials = ['email' => $customer->email, 'password' => 'existing-newsroom-password'];

        // Matching email alone never grants a commercial account or starts linking.
        $this->post($portal.'/login', $credentials)->assertSessionHasErrors('email');
        $this->assertDatabaseCount('customer_security_tokens', 0);
        DB::table('customer_organisations')->insert(['organisation_id' => $site->organisation_id, 'customer_account_id' => $customer->id]);
        $owner->forceFill(['must_change_password' => true])->save();
        $this->post($portal.'/login', $credentials)->assertSessionHasErrors('email');
        $this->assertDatabaseCount('customer_security_tokens', 0);
        $owner->forceFill(['must_change_password' => false])->save();

        $this->post($portal.'/login', $credentials)->assertRedirect($portal.'/security/reset');
        $this->assertGuest('customer');
        $this->assertTrue(Hash::check('existing-customer-password', $customer->fresh()->password));
        $this->assertDatabaseHas('customer_security_tokens', ['customer_account_id' => $customer->id, 'purpose' => 'reset']);
        $code = str_repeat('b', 64);
        DB::table('customer_security_tokens')->where('customer_account_id', $customer->id)->update(['digest' => hash('sha256', $code)]);
        $this->post($portal.'/security/reset', ['code' => $code, 'password' => $credentials['password'], 'password_confirmation' => $credentials['password']])->assertRedirect($portal.'/login');
        $this->post($portal.'/login', $credentials)->assertRedirect($portal);
        $this->get($portal)->assertRedirect($portal.'/mfa');
        $this->assertSame('JBSWY3DPEHPK3PXP', $customer->fresh()->totp_secret);
    }

    public function test_existing_organisation_is_not_silently_transferred_to_another_owner_email(): void
    {
        $site = $this->site($this->configurePlatform(), 'first');
        $owner = $this->owner($site, 'owner@example.org');
        $other = $this->customer('commercial@example.org');
        DB::table('customer_organisations')->insert(['organisation_id' => $site->organisation_id, 'customer_account_id' => $other->id]);
        $this->expectException(ValidationException::class);
        DB::transaction(fn () => app(PublisherCustomerAccounts::class)->linkExisting($site, $owner));
    }

    public function test_same_email_without_commercial_link_does_not_grant_newsroom_access(): void
    {
        $site = $this->site($this->configurePlatform(), 'first');
        $customer = $this->customer('owner@example.org');
        $this->owner($site, $customer->email);
        $this->assertNull(app(PublisherOwnerSignIn::class)->owner($customer, $site));
        $this->actingAs($customer, 'customer')->withSession([
            'customer_id' => $customer->id, 'customer_version' => $customer->session_version,
        ]);
        $this->get('https://admin.example.org/platform-admin/customer/publishers/'.$site->id.'/newsroom-sign-in?challenge='.str_repeat('a',64))
            ->assertNotFound();
    }

    public function test_superadmin_can_link_existing_owner_to_customer_from_publisher_page(): void
    {
        $site = $this->site($this->configurePlatform(), 'first');
        $owner = $this->owner($site, 'owner@example.org');
        $existing = $this->customer($owner->email);
        $admin = $this->admin();
        $this->actingAs($admin, 'platform')->withSession([
            'platform.session.user' => $admin->id, 'platform.session.version' => $admin->session_version,
        ]);
        $url = 'https://admin.example.org/platform-admin/organisations/'.$site->organisation_id.'/sites/'.$site->id.'/owners/'.$owner->id.'/customer';
        $this->post($url, ['confirmed' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customer_organisations', ['organisation_id' => $site->organisation_id, 'customer_account_id' => $existing->id]);
        $this->assertDatabaseCount('customer_accounts', 1);
        $this->assertSame($owner->id, app(PublisherOwnerSignIn::class)->owner($existing, $site)->id);
    }

    public function test_customer_sso_is_one_use_and_bound_to_browser_site_and_current_authorization(): void
    {
        $plan = $this->configurePlatform();
        $site = $this->site($plan, 'first');
        $otherSite = $this->site($plan, 'second');
        $customer = $this->customer('owner@example.org');
        $owner = $this->owner($site, $customer->email);
        DB::table('customer_organisations')->insert(['organisation_id' => $site->organisation_id, 'customer_account_id' => $customer->id]);
        $sso = app(PublisherOwnerSignIn::class);
        $challenge = str_repeat('a', 64);
        $sessions = app(CustomerSession::class);
        $portalToken = $sessions->start($customer);
        $token = $sso->issue($customer, $site, $challenge, $portalToken);
        $this->assertNull($sso->consume($otherSite, $token, $challenge));
        $this->assertNull($sso->consume($site, $token, str_repeat('b', 64)));
        $grant = $sso->consume($site, $token, $challenge);
        $this->assertSame($owner->id, $grant['user_id']);
        $this->assertNull($sso->consume($site, $token, $challenge));
        $this->assertTrue($sso->validSession($grant, $site));
        $sso->revokePortalSession($portalToken);
        $this->assertFalse($sso->validSession($grant, $site));
        $owner->forceFill(['session_version' => $owner->session_version + 1])->save();
        $this->assertFalse($sso->validSession($grant, $site));
        $second = $sso->issue($customer, $site, $challenge, $sessions->start($customer));
        $customer->update(['active' => false]);
        $this->assertNull($sso->consume($site, $second, $challenge));
    }

    public function test_existing_linked_customer_opens_newsroom_without_changing_pending_editorial_credentials(): void
    {
        $site = $this->site($this->configurePlatform(), 'first');
        $customer = $this->customer('owner@example.org');
        $owner = $this->owner($site, $customer->email);
        $owner->forceFill(['password_setup_pending' => true])->save();
        DB::table('customer_organisations')->insert(['organisation_id' => $site->organisation_id, 'customer_account_id' => $customer->id]);
        $this->actingAs($customer, 'customer')->withSession([
            'customer_id' => $customer->id, 'customer_version' => $customer->session_version,
        ]);
        $this->get('https://admin.example.org/platform-admin/customer')->assertOk()->assertSee('Open newsroom');
        $start = $this->get('https://'.$site->domain.'/newsroom/customer-sign-in')->assertRedirect();
        $authorization = $start->headers->get('Location');
        $this->assertStringStartsWith('https://admin.example.org/platform-admin/customer/publishers/'.$site->id.'/newsroom-sign-in?', $authorization);
        $callback = $this->get($authorization)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://'.$site->domain.'/newsroom/customer-sign-in/complete?', $callback);
        $this->get($callback)->assertRedirect('https://'.$site->domain.'/newsroom');
        $this->assertAuthenticatedAs($owner, 'web');
        $this->assertTrue($owner->fresh()->password_setup_pending);
        $this->assertSame($customer->id, session('publisher_customer_sso.customer_id'));
        Auth::shouldUse('web');
        $this->get('https://'.$site->domain.'/login')->assertRedirect('https://'.$site->domain.'/newsroom');
        $this->get($callback)->assertForbidden();
        $customer->update(['session_version' => $customer->session_version + 1]);
        $this->get('https://'.$site->domain.'/newsroom/customer-sign-in')->assertRedirect();
        $this->assertGuest('web');
    }

    public function test_customer_and_linked_newsroom_share_activity_and_expiry(): void
    {
        $this->freezeTime();
        $site = $this->site($this->configurePlatform(), 'idle-owner');
        $customer = $this->customer('idle-owner@example.org');
        $this->owner($site, $customer->email);
        DB::table('customer_organisations')->insert(['organisation_id' => $site->organisation_id, 'customer_account_id' => $customer->id]);
        $portal = 'https://admin.example.org/platform-admin/customer';
        $newsroom = 'https://'.$site->domain.'/newsroom';
        $this->actingAs($customer, 'customer');
        $this->get($portal)->assertOk()->assertSee('session-idle-remaining', false);
        $marker = session(CustomerSession::KEY);
        $authorization = $this->get($newsroom.'/customer-sign-in')->assertRedirect()->headers->get('Location');
        $callback = $this->get($authorization)->assertRedirect()->headers->get('Location');
        $this->get($callback)->assertRedirect($newsroom);
        Auth::shouldUse('web');

        $this->travel(840)->seconds();
        $this->getJson($newsroom.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','60');
        $this->travel(30)->seconds();
        $this->postJson($newsroom.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','900');
        // Customer dashboard shares the newsroom's renewed deadline, not a separate lifetime.
        $this->getJson($portal.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','900');
        $this->travel(899)->seconds();
        $this->getJson($portal.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','1');
        $this->postJson($portal.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','900');
        $this->getJson($newsroom.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','900');
        $this->travel(900)->seconds();
        $this->postJson($newsroom.'/session/activity')->assertUnauthorized();
        $this->assertGuest('web');
        // A separate host can still hold its own old cookie/session stamp. It cannot revive the marker.
        $this->withSession(['customer_id'=>$customer->id,'customer_version'=>$customer->session_version,CustomerSession::KEY=>$marker]);
        $this->get($portal)->assertRedirect($portal.'/login');
        $this->assertGuest('customer');
        $this->assertSame(0,app(CustomerSession::class)->touch($marker,$customer->id,$customer->session_version));
        $this->get($portal)->assertRedirect($portal.'/login');
    }

    public function test_linked_newsroom_logout_revokes_only_its_originating_customer_browser(): void
    {
        $site = $this->site($this->configurePlatform(), 'logout-owner');
        $customer = $this->customer('logout-owner@example.org');
        $this->owner($site, $customer->email);
        DB::table('customer_organisations')->insert(['organisation_id' => $site->organisation_id, 'customer_account_id' => $customer->id]);
        $portal = 'https://admin.example.org/platform-admin/customer';
        $origin = 'https://'.$site->domain;
        $this->actingAs($customer, 'customer');
        $marker = session(CustomerSession::KEY);
        $sessions=app(CustomerSession::class);
        $otherBrowser=$sessions->start($customer);
        $authorization = $this->get($origin.'/newsroom/customer-sign-in')->assertRedirect()->headers->get('Location');
        $callback = $this->get($authorization)->assertRedirect()->headers->get('Location');
        $this->get($callback)->assertRedirect($origin.'/newsroom');
        Auth::shouldUse('web');
        $this->post($origin.'/logout')->assertRedirect();
        $this->assertSame(0,$sessions->remaining($marker,$customer->id,$customer->session_version));
        $this->assertGreaterThan(0,$sessions->remaining($otherBrowser,$customer->id,$customer->session_version));
        $this->withSession(['customer_id'=>$customer->id,'customer_version'=>$customer->session_version,CustomerSession::KEY=>$marker]);
        $this->get($portal)->assertRedirect($portal.'/login');
    }
}
