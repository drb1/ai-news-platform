<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Tenancy\PendingPublisherDomains;

final class PendingDomainInventory extends Command
{
    protected $signature = 'platform:pending-domain-inventory';
    protected $description = 'Return a read-only, secret-free inventory for the central host reconciler';

    public function handle(): int
    {
        if (config('remote.mode')) {
            $this->error('Central installation required.');
            return self::FAILURE;
        }
        $rows = DB::table('pending_publisher_domains as p')
            ->join('websites as w', 'w.id', '=', 'p.website_id')
            ->orderBy('p.website_id')
            ->get(['p.id as request_id', 'p.website_id', 'p.hostname', 'p.original_hostname',
                'p.expires_at', 'p.ownership_verified_at', 'p.refresh_requested_at', 'w.domain', 'w.active', 'w.remote_server_id']);
        $domains = [];
        foreach ($rows as $row) {
            $status = 'ELIGIBLE';
            if (!Carbon::parse($row->expires_at)->isFuture()) {
                $status = 'EXPIRED';
            } elseif (!$row->active || $row->remote_server_id !== null || $row->domain !== $row->original_hostname
                || !PendingPublisherDomains::validExternalHost($row->hostname)) {
                $status = 'INELIGIBLE';
            } elseif (!$row->ownership_verified_at) {
                $status = 'OWNERSHIP_PENDING';
            }
            $domains[] = [
                'request_id' => (int) $row->request_id,
                'website_id' => (int) $row->website_id,
                'hostname' => $row->hostname,
                'status' => $status,
            ];
            if ($row->refresh_requested_at) {
                $domains[array_key_last($domains)]['refresh_requested_at'] = Carbon::parse($row->refresh_requested_at)->timestamp;
            }
        }
        $this->line(json_encode(['mode' => 'read_only', 'domains' => $domains], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }
}
