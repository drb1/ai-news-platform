<?php

namespace App\Console\Commands;

use App\Tenancy\ExternalDomainReadiness;
use App\Tenancy\TransactionalDomainCutover;
use Illuminate\Console\Command;
use RuntimeException;

final class TransactionalDomainCutoverCommand extends Command
{
    protected $signature = 'platform:domain-cutover {website : Website ID}
        {--activate : Commit prepared canonical hostname}
        {--rollback= : Exact active cutover UUID}
        {--release-host= : Release a verified rolled-back external hostname}
        {--origin-ip= : Verified origin IPv4}
        {--current-proof= : Trusted host verified old proof}
        {--pending-proof= : Trusted host verified new proof}
        {--cutover-id= : Exact host coordinator generated cutover UUID}
        {--confirm : Explicit operator approval}';
    protected $description = 'Operator-only transactional domain cutover database engine (disabled by default)';

    public function handle(TransactionalDomainCutover $engine): int
    {
        $id = filter_var($this->argument('website'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $activate = (bool) $this->option('activate');
        $rollback = $this->option('rollback');
        $release = $this->option('release-host');
        $actions = (int) $activate + (int) ($rollback !== null) + (int) ($release !== null);
        if (!$id || config('remote.mode') || $actions > 1 || ($actions && !$this->option('confirm'))) {
            $this->error('Valid central website ID and explicit approval required.');
            return self::FAILURE;
        }
        try {
            if ($activate) {
                $origin = (string) $this->option('origin-ip');
                if (!ExternalDomainReadiness::validOrigin($origin)) {
                    throw new RuntimeException('Verified origin IPv4 required.');
                }
                $cutover = (string) $this->option('cutover-id');
                if (!\Illuminate\Support\Str::isUuid($cutover)) {
                    throw new RuntimeException('Exact coordinator cutover UUID required.');
                }
                $report = $engine->activate($id, $origin, (string) $this->option('current-proof'), (string) $this->option('pending-proof'), null, $cutover);
            } elseif ($rollback !== null) {
                $report = $engine->rollback($id, (string) $rollback);
            } elseif ($release !== null) {
                $report = $engine->release($id, (string) $release, (string) $this->option('cutover-id'),
                    (string) $this->option('current-proof'));
            } else {
                $report = $engine->status($id);
            }
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (RuntimeException $e) {
            // Never print encrypted snapshots, tokens or SQL bindings.
            $this->error('Cutover refused or failed; review state before retrying.');
            return self::FAILURE;
        }
    }
}
