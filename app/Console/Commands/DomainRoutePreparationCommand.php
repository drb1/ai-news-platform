<?php

namespace App\Console\Commands;

use App\Tenancy\DomainRoutePreparation;
use App\Tenancy\ExternalDomainReadiness;
use Illuminate\Console\Command;

final class DomainRoutePreparationCommand extends Command
{
    protected $signature = 'platform:domain-route-preparation {website : Website ID} {--origin-ip= : Verified public origin IPv4}';
    protected $description = 'Return a read-only full-route preparation plan for an eligible pending hostname';

    public function handle(DomainRoutePreparation $preparation): int
    {
        $id = filter_var($this->argument('website'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $origin = (string) $this->option('origin-ip');
        if (!$id || config('remote.mode') || !ExternalDomainReadiness::validOrigin($origin)) {
            $this->error('Valid central website ID and public origin IPv4 required.');
            return self::FAILURE;
        }
        $report = $preparation->plan($id, $origin);
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $report['status'] === 'PREFLIGHT_READY' ? self::SUCCESS : self::FAILURE;
    }
}
