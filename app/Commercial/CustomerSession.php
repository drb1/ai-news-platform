<?php
namespace App\Commercial;

use App\Models\CustomerAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Cache};

/** One revocable, sliding idle deadline per customer browser, shared with its SSO newsrooms. */
final class CustomerSession
{
    public const IDLE_SECONDS = 900;
    public const KEY = 'publisher_sso_portal';

    private function cacheKey(string $token): string
    {
        return 'publisher-sso:portal:'.hash('sha256', $token);
    }

    public function start(CustomerAccount $customer): string
    {
        $token = bin2hex(random_bytes(32));
        $expires = now()->timestamp + self::IDLE_SECONDS;
        abort_unless(Cache::add($this->cacheKey($token), [
            'customer_id' => (int) $customer->id,
            'customer_version' => (int) $customer->session_version,
            'expires' => $expires,
        ], self::IDLE_SECONDS), 503);
        return $token;
    }

    private function remainingFor(mixed $record, int $id, int $version): int
    {
        if (!is_array($record) || ($record['customer_id'] ?? null) !== $id
            || ($record['customer_version'] ?? null) !== $version
            || !is_int($record['expires'] ?? null)) {
            return 0;
        }
        return max(0, min(self::IDLE_SECONDS, $record['expires'] - now()->timestamp));
    }

    public function remaining(mixed $token, int $id, int $version): int
    {
        if (!PublisherOwnerSignIn::validToken($token)) return 0;
        return $this->remainingFor(Cache::get($this->cacheKey($token)), $id, $version);
    }

    public function touch(mixed $token, int $id, int $version): int
    {
        if (!PublisherOwnerSignIn::validToken($token)) return 0;
        $key = $this->cacheKey($token);
        // The same lock is used by logout. An expired/revoked marker can never be recreated by a late activity request.
        return Cache::lock($key.':lock', 10)->block(3, function () use ($key, $id, $version) {
            $record = Cache::get($key);
            if ($this->remainingFor($record, $id, $version) === 0) return 0;
            $record['expires'] = now()->timestamp + self::IDLE_SECONDS;
            abort_unless(Cache::put($key, $record, self::IDLE_SECONDS), 503);
            return self::IDLE_SECONDS;
        });
    }

    public function revoke(mixed $token): void
    {
        if (!PublisherOwnerSignIn::validToken($token)) return;
        $key = $this->cacheKey($token);
        Cache::lock($key.':lock', 10)->block(3, fn () => Cache::forget($key));
    }

    public function clear(Request $request): void
    {
        $this->revoke($request->session()->pull(self::KEY));
        Auth::guard('customer')->logout();
        $request->session()->forget([
            'customer_id','customer_version','customer_cart','customer_order_nonce','customer_order_quote',
            'customer_mfa','customer_enrollment','customer_promotion','customer_promotion_quote',
            'customer_agreement_quote','publisher_package_quote','publisher_package_nonce','publisher_package_agreement',
        ]);
        // Destroy the previous session ID while leaving unrelated guards on this host independent.
        $request->session()->regenerate(true);
    }

    public function activityResponse(Request $request)
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($request->attributes->has('customer_session_remaining')) {
            $headers['X-Session-Remaining'] = (string) $request->attributes->get('customer_session_remaining');
        }
        return response()->noContent(204, $headers);
    }
}
