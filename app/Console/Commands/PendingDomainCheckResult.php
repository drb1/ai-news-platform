<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PendingDomainCheckResult extends Command
{
    protected $signature = 'platform:domain-check-result {website} {request} {status} {--retry-in=900}';
    protected $description = 'Record an allowlisted, secret-free host verification result';
    public const STATUSES = ['OWNERSHIP_PENDING','OWNERSHIP_VERIFIED','OWNERSHIP_TXT_MISSING','DNS_LOOKUP_FAILED',
        'IPV4_MISSING','IPV6_REVIEW_REQUIRED','ORIGIN_MISMATCH','DNS_READY','TLS_READY','TLS_PENDING',
        'PROBE_RETRY_REQUIRED','REQUEST_CHANGED','REQUEST_EXPIRED','SITE_CHANGED','HOSTNAME_CONFLICT',
        'OWNERSHIP_NOT_VERIFIED','INVALID_HOSTNAME','RETRY_REQUIRED','ACTIVATION_RECHECK_FAILED','ROUTING_REVIEW_REQUIRED'];

    public function handle(): int
    {
        $website = filter_var($this->argument('website'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $request = filter_var($this->argument('request'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $delay = filter_var($this->option('retry-in'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>900]]);
        $status = $this->argument('status');
        if (config('remote.mode') || !$website || !$request || $delay === false || !in_array($status, self::STATUSES, true)) {
            return self::FAILURE;
        }
        $query = DB::table('pending_publisher_domains')->where('website_id', $website)->where('id', $request);
        $values = ['last_checked_at'=>now(), 'next_check_at'=>now()->addSeconds($delay)];
        // Keep a more specific ownership result recorded by the ownership verifier.
        if ($status !== 'OWNERSHIP_PENDING') {
            $values['last_check_status'] = $status;
        }
        $query->update($values);
        return self::SUCCESS;
    }
}
