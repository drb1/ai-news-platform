<?php

namespace App\Console\Commands;

use App\Tenancy\ExternalDomainReadiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ExternalDomainReadinessCommand extends Command
{
    protected $signature = 'platform:pending-domain-readiness {--origin-ip= : Verified public origin IPv4} {--website= : Optional website ID}';
    protected $description = 'Report pending external domain DNS readiness without changing any state';

    public function handle(ExternalDomainReadiness $readiness): int
    {
        $origin = (string) $this->option('origin-ip');
        if (config('remote.mode') || !ExternalDomainReadiness::validOrigin($origin)) {
            $this->error('Run on the central installation with an explicitly verified public origin IPv4.');
            return self::FAILURE;
        }
        $id = $this->option('website');
        if ($id !== null && !filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            $this->error('Invalid website ID.');
            return self::FAILURE;
        }
        $ids = $id !== null ? [(int) $id] : DB::table('pending_publisher_domains')->orderBy('website_id')->pluck('website_id')->all();
        $reports = [];
        foreach ($ids as $websiteId) {
            $reports[] = $readiness->report((int) $websiteId, $origin);
        }
        $this->line(json_encode([
            'mode' => 'read_only',
            'origin_ipv4' => $origin,
            'total' => count($reports),
            'dns_ready' => count(array_filter($reports, fn ($row) => $row['status'] === 'DNS_READY')),
            'domains' => $reports,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
