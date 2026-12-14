<?php

namespace App\Commercial;

use App\Models\CustomerAccount;
use App\Models\User;
use App\Models\Website;
use App\Tenancy\PlatformDomains;
use Illuminate\Support\Facades\Cache;

/**
 * Short-lived, one-use browser-bound handoff across separate canonical hosts.
 * No password sharing, wildcard cookie requirement or editor privilege grant.
 */
final class PublisherOwnerSignIn
{
    public function owner(CustomerAccount $customer, Website $site): ?User
    {
        if (config('remote.mode') || !$customer->active || $customer->setup_hash !== null
            || !CustomerSecurity::verified($customer) || !$site->active || $site->remote_server_id !== null
            || !$site->domain_verified_at || !PlatformDomains::validHost($site->domain)
            || !app(CustomerAccess::class)->sites($customer->id)->where('id', $site->id)->exists()
            || !$site->organisation->licence?->isActive()
            || !in_array('cms', $site->organisation->licence->plan?->features ?? [], true)) {
            return null;
        }
        return $site->members()->wherePivot('role', 'owner')->where('users.role', 'editor')
            ->whereRaw('LOWER(users.email) = ?', [strtolower($customer->email)])
            ->whereNull('users.suspended_at')->first();
    }

    public static function validToken(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    private function portalKey(string $session): string
    {
        return 'publisher-sso:portal:'.hash('sha256', $session);
    }

    public function revokePortalSession(mixed $session): void
    {
        if (self::validToken($session)) {
            Cache::forget($this->portalKey($session));
        }
    }

    public function issue(CustomerAccount $customer, Website $site, string $challenge, string $portalSession): string
    {
        abort_unless(self::validToken($challenge) && self::validToken($portalSession), 403);
        $owner = $this->owner($customer, $site);
        abort_unless($owner, 403, 'No matching publisher owner is linked to this customer account.');
        // The handoff remains revocable from the originating customer browser.
        $portalKey = $this->portalKey($portalSession);
        abort_unless(Cache::put($portalKey, [
            'customer_id' => $customer->id, 'customer_version' => (int) $customer->session_version,
        ], now()->addMinutes(max(1, min(1440, (int) config('session.lifetime', 90))))), 503);
        $token = bin2hex(random_bytes(32));
        $key = 'publisher-sso:grant:'.hash('sha256', $token);
        abort_unless(Cache::add($key, [
            'customer_id' => $customer->id, 'customer_version' => (int) $customer->session_version,
            'user_id' => $owner->id, 'user_version' => (int) $owner->session_version,
            'website_id' => $site->id, 'hostname' => $site->domain,
            'challenge_digest' => hash('sha256', $challenge), 'portal_session' => $portalSession,
            'expires' => now()->addSeconds(60)->timestamp,
        ], 60), 503);
        return $token;
    }

    public function consume(Website $site, string $token, string $challenge): ?array
    {
        if (!self::validToken($token) || !self::validToken($challenge)) {
            return null;
        }
        $key = 'publisher-sso:grant:'.hash('sha256', $token);
        return Cache::lock($key.':lock', 10)->get(function () use ($key, $site, $challenge) {
            $grant = Cache::get($key);
            if (!is_array($grant) || $grant['website_id'] !== $site->id || $grant['hostname'] !== $site->domain
                || $grant['expires'] <= now()->timestamp
                || !hash_equals($grant['challenge_digest'], hash('sha256', $challenge))) {
                return null;
            }
            Cache::forget($key);
            if (!$this->validSession($grant, $site)) {
                return null;
            }
            return $grant;
        }) ?: null;
    }

    public function validSession(array $grant, Website $site): bool
    {
        if (($grant['website_id'] ?? null) !== $site->id || ($grant['hostname'] ?? null) !== $site->domain) {
            return false;
        }
        $portalSession = $grant['portal_session'] ?? null;
        if (!self::validToken($portalSession)) {
            return false;
        }
        $portal = Cache::get($this->portalKey($portalSession));
        if (!is_array($portal) || $portal['customer_id'] !== ($grant['customer_id'] ?? null)
            || $portal['customer_version'] !== ($grant['customer_version'] ?? null)) {
            return false;
        }
        $customer = CustomerAccount::find($grant['customer_id'] ?? 0);
        if (!$customer || (int) $customer->session_version !== ($grant['customer_version'] ?? null)) {
            return false;
        }
        $owner = $this->owner($customer, $site);
        return $owner && $owner->id === ($grant['user_id'] ?? null)
            && (int) $owner->session_version === ($grant['user_version'] ?? null);
    }
}
