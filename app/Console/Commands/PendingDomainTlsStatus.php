<?php

namespace App\Console\Commands;

use App\Tenancy\ExternalDomainReadiness;
use App\Tenancy\PendingDomainTlsReadiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PendingDomainTlsStatus extends Command
{
    protected $signature = 'platform:pending-domain-tls {--website= : Website ID} {--origin-ip= : Verified public origin IPv4} {--record= : Trusted host probe proof} {--clear : Invalidate prior probe result}';
    protected $description = 'Report or maintain operator-attested external domain TLS readiness';

    public function handle(PendingDomainTlsReadiness $tls): int
    {
        $raw = $this->option('website');
        $id = $raw === null ? null : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $record = $this->option('record');
        $clear = (bool) $this->option('clear');
        $origin = (string) $this->option('origin-ip');
        if (config('remote.mode') || $id === false || ($record !== null && $clear)
            || (($record !== null || $clear) && !$id)
            || (!$clear && !ExternalDomainReadiness::validOrigin($origin))) {
            $this->error('Invalid central operator command arguments.');
            return self::FAILURE;
        }
        if ($clear) {
            $ok = $tls->clear($id);
            $this->line($ok ? 'TLS_STATUS=CLEARED' : 'TLS_STATUS=FAILED');
            return $ok ? self::SUCCESS : self::FAILURE;
        }
        if ($record !== null) {
            $ok = $tls->record($id, $origin, (string) $record);
            $this->line($ok ? 'TLS_STATUS=RECORDED' : 'TLS_STATUS=REJECTED');
            return $ok ? self::SUCCESS : self::FAILURE;
        }
        $ids = $id ? [$id] : DB::table('pending_publisher_domains')->orderBy('website_id')->pluck('website_id')->all();
        $reports = array_map(fn ($website) => $tls->report((int) $website, $origin), $ids);
        $this->line(json_encode([
            'mode' => 'read_only',
            'origin_ipv4' => $origin,
            'total' => count($reports),
            'tls_ready' => count(array_filter($reports, fn ($r) => $r['tls_status'] === 'TLS_READY')),
            'domains' => $reports,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
