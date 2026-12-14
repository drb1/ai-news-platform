<?php

namespace App\Console\Commands;

use App\Tenancy\PublisherDomainOperations;
use Illuminate\Console\Command;

final class PublisherDomainOperationCommand extends Command
{
    protected $signature = 'platform:domain-operation {--claim} {--finish=} {--result=}';
    protected $description = 'Trusted local host worker approval handoff; never runs shell commands';

    public function handle(PublisherDomainOperations $operations): int
    {
        if (config('remote.mode') || ((int) $this->option('claim') + (int) ($this->option('finish') !== null)) !== 1) {
            return self::FAILURE;
        }
        if ($this->option('claim')) {
            $this->line(json_encode(['operation' => $operations->claim()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        }
        return $operations->finish((string) $this->option('finish'), (string) $this->option('result'))
            ? self::SUCCESS : self::FAILURE;
    }
}
