<?php

namespace App\Console\Commands;

use App\Tenancy\VerifiedWwwAlias;
use Illuminate\Console\Command;
use RuntimeException;

final class VerifiedWwwAliasCommand extends Command
{
    protected $signature = 'platform:www-alias {website : Website ID}
        {--request : Reserve the optional www hostname}
        {--plan : Read-only fresh DNS and identity plan}
        {--activate : Record trusted host HTTPS verification and enable redirect}
        {--disable : Disable redirect without releasing reservation}
        {--release : Release exact disabled alias after host route cleanup}
        {--alias-id= : Exact alias ID}
        {--hostname= : Exact www hostname}
        {--origin-ip= : Verified public origin IPv4}
        {--proof= : Trusted host proof}
        {--confirm : Explicit operator approval}';
    protected $description = 'Prepare and manage an optional www alias of an activated external publisher';

    public function handle(VerifiedWwwAlias $aliases): int
    {
        $id = filter_var($this->argument('website'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actions = array_values(array_filter(['request', 'plan', 'activate', 'disable', 'release'],
            fn ($option) => (bool) $this->option($option)));
        $action = $actions[0] ?? 'status';
        if (!$id || config('remote.mode') || count($actions) > 1
            || (in_array($action, ['request', 'activate', 'disable', 'release'], true) && !$this->option('confirm'))) {
            $this->error('Valid central website ID and explicit approval required.');
            return self::FAILURE;
        }
        try {
            $aliasId = filter_var($this->option('alias-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (in_array($action, ['activate', 'disable', 'release'], true) && !$aliasId) {
                throw new RuntimeException('Exact alias ID required.');
            }
            $origin = (string) $this->option('origin-ip');
            $report = match ($action) {
                'request' => (function () use ($aliases, $id) {
                    $row = $aliases->request($id);
                    return ['status' => 'REQUESTED', 'website_id' => $id, 'alias_id' => (int) $row->id,
                        'hostname' => $row->hostname, 'state' => $row->www_state,
                        'txt_name' => '_news-platform.'.$row->hostname, 'txt_value' => 'news-platform='.$row->www_token];
                })(),
                'plan' => $aliases->plan($id, $origin),
                'activate' => $aliases->activate($id, $origin, $aliasId, (string) $this->option('proof')),
                'disable' => $aliases->disable($id, $aliasId),
                'release' => $aliases->release($id, $aliasId, (string) $this->option('hostname'), (string) $this->option('proof')),
                default => $aliases->status($id),
            };
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            return $action === 'plan' && $report['status'] !== 'DNS_READY' ? self::FAILURE : self::SUCCESS;
        } catch (RuntimeException $e) {
            $this->error('WWW alias operation refused or failed; review publisher and alias status.');
            return self::FAILURE;
        }
    }
}
