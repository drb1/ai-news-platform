<?php

namespace App\Console\Commands;

use App\Tenancy\ExternalDomainReadiness;
use App\Tenancy\PendingDomainProbe;
use Illuminate\Console\Command;

final class PendingDomainProbePlan extends Command
{
    protected $signature = 'platform:pending-domain-probe {website : Website ID} {--origin-ip= : Verified public origin IPv4}';
    protected $description = 'Generate a read-only TLS probe plan for one DNS-ready pending domain';

    public function handle(PendingDomainProbe $probe): int
    {
        $id = filter_var($this->argument('website'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $origin = (string) $this->option('origin-ip');
        if (!$id || config('remote.mode') || !ExternalDomainReadiness::validOrigin($origin)) {
            $this->error('Specify a valid website ID and public IPv4 on the central installation.');
            return self::FAILURE;
        }
        $plan = $probe->plan($id, $origin);
        $this->line(json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $plan['status'] === 'DNS_READY' ? self::SUCCESS : self::FAILURE;
    }
}
