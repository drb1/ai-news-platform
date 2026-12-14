<?php

namespace App\Console\Commands;

use App\Tenancy\DomainCutoverPreflight;
use App\Tenancy\ExternalDomainReadiness;
use Illuminate\Console\Command;

final class DomainCutoverPreflightCommand extends Command
{
    protected $signature = 'platform:domain-cutover-preflight {website : Website ID} {--origin-ip= : Verified public origin IPv4}';
    protected $description = 'Read-only assessment of pending external domain cutover prerequisites';

    public function handle(DomainCutoverPreflight $preflight): int
    {
        $id = filter_var($this->argument('website'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $origin = (string) $this->option('origin-ip');
        if (!$id || config('remote.mode') || !ExternalDomainReadiness::validOrigin($origin)) {
            $this->error('Valid website ID and verified public origin IPv4 are required on the central installation.');
            return self::FAILURE;
        }
        $report = $preflight->report($id, $origin);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $report['status'] === 'PREFLIGHT_READY' ? self::SUCCESS : self::FAILURE;
    }
}
