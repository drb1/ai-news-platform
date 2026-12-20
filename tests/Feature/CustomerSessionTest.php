<?php
namespace Tests\Feature;

use App\Commercial\CustomerSession;
use App\Models\CustomerAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class CustomerSessionTest extends TestCase
{
    use RefreshDatabase;
    private const ROOT='http://localhost/platform-admin/customer';

    public function test_real_login_activity_and_read_only_status_enforce_fifteen_minute_idle_timeout(): void
    {
        $this->freezeTime();
        config(['reader.captcha_enabled'=>false,'cache.default'=>'array','session.lifetime'=>90]);
        $a=CustomerAccount::create(['name'=>'Idle customer','email'=>'idle@example.test','password'=>'fixture-password-123']);
        $login=['email'=>$a->email,'password'=>'fixture-password-123'];
        $this->post(self::ROOT.'/login',$login)->assertRedirect(self::ROOT);
        $marker=session(CustomerSession::KEY);
        $this->assertNotEmpty($marker);
        $this->get(self::ROOT)->assertOk()->assertSee('name="session-idle-remaining" content="900"',false)
            ->assertSee('name="session-activity-url" content="/platform-admin/customer/session/activity"',false);

        $this->travel(840)->seconds();
        $this->getJson(self::ROOT.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','60');
        $this->travel(30)->seconds();
        $this->postJson(self::ROOT.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','900');
        $this->travel(899)->seconds();
        $this->getJson(self::ROOT.'/session/activity')->assertNoContent()->assertHeader('X-Session-Remaining','1');
        $this->travel(1)->seconds();
        $this->postJson(self::ROOT.'/session/activity')->assertUnauthorized();
        $this->assertGuest('customer');
        $this->assertSame(0,app(CustomerSession::class)->touch($marker,$a->id,$a->session_version));
        $this->get(self::ROOT)->assertRedirect(self::ROOT.'/login');
        $this->get(self::ROOT.'/login')->assertOk()->assertDontSee('name="session-activity-url"',false);
        $this->post(self::ROOT.'/login',$login)->assertRedirect(self::ROOT);
        $this->assertNotSame($marker,session(CustomerSession::KEY));
        $this->get(self::ROOT)->assertOk();
    }

    public function test_expired_mfa_and_old_customer_stamps_cannot_bypass_idle_timeout(): void
    {
        $this->freezeTime();
        config(['cache.default'=>'array']);
        $a=CustomerAccount::create(['name'=>'MFA customer','email'=>'idle-mfa@example.test','password'=>'fixture-password-123']);
        $this->actingAs($a,'customer');
        $this->get(self::ROOT.'/mfa')->assertOk();
        $this->travel(15)->minutes();
        $this->get(self::ROOT.'/mfa')->assertRedirect(self::ROOT.'/login');
        $this->assertGuest('customer');
        // Pre-release sessions with a valid account stamp but no live idle marker must reauthenticate.
        $this->actingAs($a,'customer')->withSession([CustomerSession::KEY=>null]);
        $this->get(self::ROOT)->assertRedirect(self::ROOT.'/login');
    }

    public function test_customer_signout_revokes_the_browser_marker_without_reviving_it(): void
    {
        config(['cache.default'=>'array']);
        $a=CustomerAccount::create(['name'=>'Logout customer','email'=>'idle-logout@example.test','password'=>'fixture-password-123']);
        $this->actingAs($a,'customer');
        $marker=session(CustomerSession::KEY);
        $sessions=app(CustomerSession::class);
        $another=$sessions->start($a);
        $this->post(self::ROOT.'/logout')->assertRedirect(self::ROOT.'/login');
        $this->assertGuest('customer');
        $this->assertSame(0,$sessions->touch($marker,$a->id,$a->session_version));
        $this->assertGreaterThan(0,$sessions->remaining($another,$a->id,$a->session_version));
        $this->getJson(self::ROOT.'/session/activity')->assertUnauthorized();
        $this->get(self::ROOT)->assertRedirect(self::ROOT.'/login');
    }
}
