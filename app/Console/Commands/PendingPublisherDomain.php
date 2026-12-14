<?php

namespace App\Console\Commands;

use App\Tenancy\PendingPublisherDomains;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class PendingPublisherDomain extends Command
{
    protected $signature = 'platform:pending-domain {website : Website ID} {domain? : External hostname} {--verify : Check the existing TXT challenge} {--cancel : Remove the pending request only}';
    protected $description = 'Prepare an external publisher domain without changing the live hostname';

    public function handle(PendingPublisherDomains $domains): int
    {
        $id = filter_var($this->argument('website'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $host = $this->argument('domain');
        $verify = (bool) $this->option('verify');
        $cancel = (bool) $this->option('cancel');
        if (!$id || ((int) ($host !== null) + (int) $verify + (int) $cancel) !== 1) {
            $this->error('Specify a website ID and exactly one hostname, --verify or --cancel.');
            return self::FAILURE;
        }
        try {
            if ($verify) {
                $ok = $domains->verify($id);
                $this->line($ok ? 'OWNERSHIP=VERIFIED' : 'OWNERSHIP=PENDING');
                $this->line('No routing, TLS or canonical domain change performed.');
                return $ok ? self::SUCCESS : self::FAILURE;
            }
            if ($cancel) {
                $this->line($domains->cancel($id) ? 'PENDING_REQUEST=CANCELLED' : 'PENDING_REQUEST=NOT_FOUND');
                return self::SUCCESS;
            }
            $pending = $domains->request($id, $host);
            $this->line('CURRENT_DOMAIN='.$pending->original_hostname);
            $this->line('PENDING_DOMAIN='.$pending->hostname);
            $this->line('TXT_NAME=_news-platform.'.$pending->hostname);
            $this->line('TXT_VALUE=news-platform='.$pending->verification_token);
            $this->line('EXPIRES_AT='.$pending->expires_at);
            $this->line('No routing, TLS or canonical domain change performed.');
            return self::SUCCESS;
        } catch (ValidationException $e) {
            $this->error($e->getMessage());
        } catch (UniqueConstraintViolationException $e) {
            $this->error('A competing pending request already exists. Review existing requests.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->error('Eligible local publisher not found.');
        }
        return self::FAILURE;
    }
}
