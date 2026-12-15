<?php

namespace App\Tenancy;

use App\Editorial\DomainVerification;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Preparation only: never changes the canonical domain, activates a site,
 * performs an HTTP request, or writes reverse-proxy configuration.
 */
final class PendingPublisherDomains
{
    public static function validExternalHost(string $host): bool
    {
        // Reserve space for the DNS ownership TXT label.
        if (strlen($host) > 238 || !PlatformDomains::validHost($host)
            || !preg_match('/\.[a-z][a-z0-9-]*$/D', $host)
            || filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }
        foreach (array_unique(array_merge(PlatformDomains::reservedHosts(), [PlatformDomains::baseDomain()])) as $reserved) {
            if ($reserved !== '' && ($host === $reserved || str_ends_with($host, '.'.$reserved))) {
                return false;
            }
        }
        foreach (['localhost', 'local', 'internal', 'test', 'invalid', 'example', 'onion', 'home', 'lan'] as $suffix) {
            if (str_ends_with($host, '.'.$suffix)) {
                return false;
            }
        }
        return true;
    }

    public function request(int $websiteId, string $input): object
    {
        $host = strtolower(trim($input));
        if (!self::validExternalHost($host)) {
            throw ValidationException::withMessages(['domain' => 'Enter a valid external hostname outside the platform namespace.']);
        }
        return DB::transaction(function () use ($websiteId, $host) {
            $site = $this->localActiveSite($websiteId);
            PublisherDomainOperations::assertIdle($websiteId);
            if (DB::table('publisher_domain_aliases')->where('website_id', $websiteId)->exists()) {
                throw ValidationException::withMessages(['domain' => 'Resolve the existing domain cutover or rollback reservation before preparing another hostname.']);
            }
            $this->assertAvailable($host);
            $existing = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->hostname === $host && $existing->original_hostname === $site->domain
                    && Carbon::parse($existing->expires_at)->isFuture()) {
                    return $existing;
                }
                throw ValidationException::withMessages(['domain' => 'Cancel the existing pending request before replacing it.']);
            }
            if (DB::table('pending_publisher_domains')->where('hostname', $host)->exists()) {
                throw ValidationException::withMessages(['domain' => 'A pending request already exists for this hostname.']);
            }
            $id = DB::table('pending_publisher_domains')->insertGetId([
                'website_id' => $websiteId,
                'hostname' => $host,
                'original_hostname' => $site->domain,
                'verification_token' => bin2hex(random_bytes(24)),
                'expires_at' => now()->addDays(7),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return DB::table('pending_publisher_domains')->where('id', $id)->first();
        }, 3);
    }

    /** Resolver injection permits deterministic tests without network access. */
    public function verify(int $websiteId, ?callable $resolver = null): bool
    {
        $snapshot = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->first();
        if (!$snapshot || !self::validExternalHost($snapshot->hostname)
            || !Carbon::parse($snapshot->expires_at)->isFuture()) {
            return false;
        }
        $status = DomainVerification::ownershipStatus($snapshot->hostname, $snapshot->verification_token, $resolver);
        $matched = $status === 'OWNERSHIP_VERIFIED';
        return DB::transaction(function () use ($websiteId, $snapshot, $matched, $status) {
            $site = $this->localActiveSite($websiteId);
            PublisherDomainOperations::assertIdle($websiteId, allowWaitingForDns: true);
            $current = DB::table('pending_publisher_domains')->where('website_id', $websiteId)->lockForUpdate()->first();
            if (!$current || (int) $current->id !== (int) $snapshot->id
                || $current->hostname !== $snapshot->hostname
                || !hash_equals($current->verification_token, $snapshot->verification_token)
                || $current->original_hostname !== $site->domain
                || !Carbon::parse($current->expires_at)->isFuture()) {
                return false;
            }
            $this->assertAvailable($current->hostname);
            DB::table('pending_publisher_domains')->where('id', $current->id)->update([
                'ownership_verified_at' => $matched ? now() : null,
                'last_check_status' => $status,
                'last_checked_at' => now(),
                'tls_verified_at' => null,
                'tls_origin_ipv4' => null,
                'updated_at' => now(),
            ]);
            return $matched;
        }, 3);
    }

    public function cancel(int $websiteId, ?int $requestId = null): bool
    {
        return DB::transaction(function () use ($websiteId, $requestId) {
            if (config('remote.mode')) {
                throw ValidationException::withMessages(['domain' => 'Use the central installation.']);
            }
            Website::whereKey($websiteId)->whereNull('remote_server_id')->lockForUpdate()->firstOrFail();
            PublisherDomainOperations::assertIdle($websiteId);
            return DB::table('pending_publisher_domains')->where('website_id', $websiteId)
                ->when($requestId !== null, fn ($query) => $query->where('id', $requestId))->delete() > 0;
        }, 3);
    }

    private function localActiveSite(int $websiteId): Website
    {
        if (config('remote.mode')) {
            throw ValidationException::withMessages(['domain' => 'Use the central installation.']);
        }
        return Website::whereKey($websiteId)->whereNull('remote_server_id')
            ->where('active', true)->lockForUpdate()->firstOrFail();
    }

    private function assertAvailable(string $host): void
    {
        if (Website::whereRaw('LOWER(domain) = ?', [$host])->exists()
            || DB::table('publisher_domain_aliases')->where('hostname', $host)->exists()) {
            throw ValidationException::withMessages(['domain' => 'This hostname is already assigned.']);
        }
    }
}
